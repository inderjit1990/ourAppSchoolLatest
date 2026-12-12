<?php

namespace App\Services\Sms\Drivers;

use App\Models\TenantSmsWallet;
use Illuminate\Support\Facades\Http;

class Msg91SmsDriver implements SmsGatewayInterface
{
    public function send(
        string $toPhone,
        string $message,
        string $channel,
        TenantSmsWallet $wallet,
        array $meta = []
    ): array {
        $creds = $wallet->provider_credentials ?? [];
        $authKey = $creds['auth_key'] ?? '';

        if (!$authKey) {
            return [
                'success' => false,
                'provider_message_id' => null,
                'error' => 'MSG91 auth_key is not configured.',
            ];
        }

        $response = Http::withHeaders([
            'authkey' => $authKey,
            'Content-Type' => 'application/json',
        ])
            ->timeout(10)
            ->post('https://control.msg91.com/api/v5/flow/', [
                'sender' => $wallet->sender_id ?? 'SCHOOL',
                'DLT_TE_ID' => $meta['dlt_template_id'] ?? null,
                'mobiles' => ltrim($toPhone, '+'),
                'message' => $message,
                'channel' => $channel,
            ]);

        if ($response->successful()) {
            return [
                'success' => true,
                'provider_message_id' => $response->json('request_id') ?? 'msg91_ok',
                'error' => null,
            ];
        }

        return [
            'success' => false,
            'provider_message_id' => null,
            'error' => $response->json('message') ?? 'MSG91 API error (' . $response->status() . ')',
        ];
    }
}
