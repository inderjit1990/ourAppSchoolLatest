<?php

namespace App\Services\Sms\Drivers;

use App\Models\TenantSmsWallet;
use Illuminate\Support\Facades\Http;

class CustomWebhookSmsDriver implements SmsGatewayInterface
{
    public function send(
        string $toPhone,
        string $message,
        string $channel,
        TenantSmsWallet $wallet,
        array $meta = []
    ): array {
        $creds = $wallet->provider_credentials ?? [];
        $url = $creds['webhook_url'] ?? '';
        $secret = (string) ($creds['webhook_secret'] ?? '');

        if (!$url) {
            return [
                'success' => false,
                'provider_message_id' => null,
                'error' => 'Custom webhook URL is not configured.',
            ];
        }

        $payload = [
            'to' => $toPhone,
            'channel' => $channel,
            'sender_id' => $wallet->sender_id,
            'dlt_entity_id' => $wallet->dlt_entity_id,
            'dlt_template_id' => $meta['dlt_template_id'] ?? null,
            'message' => $message,
        ];

        $signature = hash_hmac('sha256', json_encode($payload), $secret);

        $response = Http::timeout(10)
            ->withHeaders(['X-Webhook-Signature' => $signature])
            ->post($url, $payload);

        if ($response->successful()) {
            return [
                'success' => true,
                'provider_message_id' => $response->json('id') ?? 'wh_ok',
                'error' => null,
            ];
        }

        return [
            'success' => false,
            'provider_message_id' => null,
            'error' => 'Webhook returned HTTP ' . $response->status(),
        ];
    }
}
