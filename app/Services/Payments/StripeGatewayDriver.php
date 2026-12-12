<?php

namespace App\Services\Payments;

use App\Models\OnlinePaymentOrder;
use App\Models\TenantPaymentGateway;
use Illuminate\Support\Facades\Http;

class StripeGatewayDriver implements OnlineGatewayInterface
{
    public function createCheckoutOrder(OnlinePaymentOrder $order, TenantPaymentGateway $config): array
    {
        if ($config->is_test_mode && empty($config->secret_key)) {
            return [
                'gateway_order_id' => 'cs_test_' . $order->order_reference,
                'checkout_url' => route('tenant.portal.parent.fees.success', $order->id),
            ];
        }

        $response = Http::withToken((string) $config->secret_key)
            ->asForm()
            ->timeout(20)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'client_reference_id' => $order->order_reference,
                'success_url' => route('tenant.portal.parent.fees.success', $order->id),
                'cancel_url' => route('tenant.portal.parent.fees'),
                'line_items[0][price_data][currency]' => strtolower($order->currency),
                'line_items[0][price_data][unit_amount]' => $order->amount,
                'line_items[0][price_data][product_data][name]' => "School Fee ({$order->order_reference})",
                'line_items[0][quantity]' => 1,
            ])
            ->throw();

        return [
            'gateway_order_id' => (string) $response->json('id'),
            'checkout_url' => $response->json('url'),
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, array $headers, string $webhookSecret): bool
    {
        $normalized = array_change_key_case($headers, CASE_LOWER);
        $sigHeader = $normalized['stripe-signature'] ?? null;
        $headerValue = is_array($sigHeader) ? ($sigHeader[0] ?? '') : (string) $sigHeader;

        if ($headerValue === '' || $webhookSecret === '') {
            return false;
        }

        $timestamp = null;
        $v1Signatures = [];

        foreach (explode(',', $headerValue) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) {
                continue;
            }
            if ($kv[0] === 't') {
                $timestamp = $kv[1];
            } elseif ($kv[0] === 'v1') {
                $v1Signatures[] = $kv[1];
            }
        }

        if (! $timestamp || empty($v1Signatures) || ! ctype_digit((string) $timestamp)) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $signedPayload = "{$timestamp}.{$rawPayload}";
        $expected = hash_hmac('sha256', $signedPayload, $webhookSecret);

        foreach ($v1Signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }
}
