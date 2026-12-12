<?php

namespace App\Services\Payments;

use App\Models\OnlinePaymentOrder;
use App\Models\TenantPaymentGateway;

interface OnlineGatewayInterface
{
    /**
     * Create a checkout order/session on the payment gateway.
     *
     * @return array{gateway_order_id: string, checkout_url?: string|null, client_payload?: array<string, mixed>}
     */
    public function createCheckoutOrder(OnlinePaymentOrder $order, TenantPaymentGateway $config): array;

    /**
     * Verify webhook HMAC signature against the exact raw unparsed request body.
     *
     * @param  array<string, mixed>  $headers
     */
    public function verifyWebhookSignature(string $rawPayload, array $headers, string $webhookSecret): bool;
}
