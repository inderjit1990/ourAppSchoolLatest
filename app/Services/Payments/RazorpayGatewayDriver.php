<?php

namespace App\Services\Payments;

use App\Models\OnlinePaymentOrder;
use App\Models\TenantPaymentGateway;
use Illuminate\Support\Facades\Http;

class RazorpayGatewayDriver implements OnlineGatewayInterface
{
    public function createCheckoutOrder(OnlinePaymentOrder $order, TenantPaymentGateway $config): array
    {
        if ($config->is_test_mode && empty($config->secret_key)) {
            return [
                'gateway_order_id' => 'order_rzp_test_' . $order->order_reference,
                'client_payload' => [
                    'key' => $config->public_key ?? 'rzp_test_key',
                    'amount' => $order->amount,
                    'currency' => $order->currency,
                ],
            ];
        }

        $response = Http::withBasicAuth((string) $config->public_key, (string) $config->secret_key)
            ->timeout(20)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $order->amount,
                'currency' => $order->currency,
                'receipt' => $order->order_reference,
            ])
            ->throw();

        return [
            'gateway_order_id' => (string) $response->json('id'),
            'client_payload' => [
                'key' => $config->public_key,
                'amount' => $order->amount,
                'currency' => $order->currency,
                'order_id' => $response->json('id'),
            ],
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, array $headers, string $webhookSecret): bool
    {
        $normalized = array_change_key_case($headers, CASE_LOWER);
        $sigHeader = $normalized['x-razorpay-signature'] ?? null;
        $signature = is_array($sigHeader) ? ($sigHeader[0] ?? '') : (string) $sigHeader;

        if ($signature === '' || $webhookSecret === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawPayload, $webhookSecret);

        return hash_equals($expected, $signature);
    }
}
