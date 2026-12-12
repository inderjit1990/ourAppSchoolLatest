<?php

namespace App\Services\Payments;

use App\Models\AuditLog;
use App\Models\OnlinePaymentOrder;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Services\UniversalFeeService;
use Illuminate\Support\Facades\DB;

class OnlinePaymentSettlementService
{
    public function __construct(protected UniversalFeeService $feeService)
    {
    }

    public function resolveDriver(string $provider): OnlineGatewayInterface
    {
        return match ($provider) {
            'razorpay' => new RazorpayGatewayDriver(),
            'stripe' => new StripeGatewayDriver(),
            'mock' => new MockGatewayDriver(),
            default => throw new \InvalidArgumentException("Unsupported payment gateway provider: {$provider}"),
        };
    }

    /**
     * Verify webhook signature against raw body and settle the order idempotently.
     *
     * @param  array<string, mixed>  $headers
     * @return array{http_status: int, message: string, order?: OnlinePaymentOrder}
     */
    public function handleWebhook(Tenant $tenant, string $provider, string $rawPayload, array $headers): array
    {
        $gateway = TenantPaymentGateway::where('tenant_id', $tenant->id)
            ->where('provider', $provider)
            ->where('is_active', true)
            ->first();

        if (! $gateway || empty($gateway->webhook_secret)) {
            return ['http_status' => 401, 'message' => 'Gateway not active or webhook secret missing.'];
        }

        $driver = $this->resolveDriver($provider);
        if (! $driver->verifyWebhookSignature($rawPayload, $headers, (string) $gateway->webhook_secret)) {
            return ['http_status' => 401, 'message' => 'Invalid webhook signature.'];
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload)) {
            return ['http_status' => 400, 'message' => 'Invalid JSON payload.'];
        }

        [$gatewayOrderId, $gatewayPaymentId] = $this->extractGatewayIds($provider, $payload);
        if (! $gatewayOrderId || ! $gatewayPaymentId) {
            return ['http_status' => 422, 'message' => 'Missing gateway order or payment identifier.'];
        }

        return DB::transaction(function () use ($tenant, $provider, $gatewayOrderId, $gatewayPaymentId, $payload) {
            $order = OnlinePaymentOrder::where('tenant_id', $tenant->id)
                ->where('gateway_order_id', $gatewayOrderId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return ['http_status' => 404, 'message' => 'Order not found.'];
            }

            // Strict idempotency: already paid or duplicate gateway_payment_id
            if ($order->status === 'paid') {
                return ['http_status' => 200, 'message' => 'Order already settled.', 'order' => $order];
            }

            $duplicatePayment = OnlinePaymentOrder::where('gateway_payment_id', $gatewayPaymentId)->exists();
            if ($duplicatePayment) {
                return ['http_status' => 200, 'message' => 'Payment already processed.', 'order' => $order];
            }

            $student = Student::where('tenant_id', $tenant->id)->findOrFail($order->student_id);
            $allocationsMap = collect($order->ledger_allocations)
                ->pluck('amount', 'ledger_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $payment = $this->feeService->recordPayment(
                $student,
                (int) $order->amount,
                'online_gateway',
                $allocationsMap,
                [
                    'reference_number' => $gatewayPaymentId,
                    'notes' => "Online {$provider} payment ({$order->order_reference})",
                    'paid_at' => now(),
                ],
                null
            );

            $order->update([
                'status' => 'paid',
                'gateway_payment_id' => $gatewayPaymentId,
                'payment_id' => $payment->id,
                'gateway_payload' => $payload,
                'paid_at' => now(),
            ]);

            AuditLog::create([
                'tenant_id' => $tenant->id,
                'user_id' => null,
                'event' => 'payment.online_settled',
                'auditable_type' => OnlinePaymentOrder::class,
                'auditable_id' => $order->id,
                'new_values' => [
                    'provider' => $provider,
                    'order_reference' => $order->order_reference,
                    'gateway_payment_id' => $gatewayPaymentId,
                    'payment_id' => $payment->id,
                    'receipt_number' => $payment->receipt_number,
                    'amount' => $order->amount,
                ],
                'ip_address' => request()?->ip(),
                'created_at' => now(),
            ]);

            return ['http_status' => 200, 'message' => 'Payment settled.', 'order' => $order->fresh('payment')];
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: ?string, 1: ?string}
     */
    protected function extractGatewayIds(string $provider, array $payload): array
    {
        if ($provider === 'razorpay') {
            $entity = $payload['payload']['payment']['entity'] ?? [];

            return [$entity['order_id'] ?? null, $entity['id'] ?? null];
        }

        if ($provider === 'stripe') {
            $obj = $payload['data']['object'] ?? [];

            return [$obj['id'] ?? null, $obj['payment_intent'] ?? ($obj['id'] ?? null)];
        }

        return [$payload['gateway_order_id'] ?? null, $payload['gateway_payment_id'] ?? null];
    }
}
