<?php

namespace App\Services\Payments;

use App\Models\OnlinePaymentOrder;
use App\Models\TenantPaymentGateway;

class MockGatewayDriver implements OnlineGatewayInterface
{
    public function createCheckoutOrder(OnlinePaymentOrder $order, TenantPaymentGateway $config): array
    {
        return [
            'gateway_order_id' => 'mock_ord_' . $order->order_reference,
            'checkout_url' => route('tenant.portal.parent.fees.mock-checkout', $order->id),
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, array $headers, string $webhookSecret): bool
    {
        $normalized = array_change_key_case($headers, CASE_LOWER);
        $sigHeader = $normalized['x-mock-signature'] ?? null;
        $signature = is_array($sigHeader) ? ($sigHeader[0] ?? '') : (string) $sigHeader;

        if ($signature === '' || $webhookSecret === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawPayload, $webhookSecret), $signature);
    }
}
