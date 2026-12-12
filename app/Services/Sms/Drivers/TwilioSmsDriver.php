<?php

namespace App\Services\Sms\Drivers;

use App\Models\TenantSmsWallet;
use Illuminate\Support\Facades\Http;

class TwilioSmsDriver implements SmsGatewayInterface
{
    public function send(
        string $toPhone,
        string $message,
        string $channel,
        TenantSmsWallet $wallet,
        array $meta = []
    ): array {
        $creds = $wallet->provider_credentials ?? [];
        $sid = $creds['account_sid'] ?? '';
        $token = $creds['auth_token'] ?? '';
        $from = $channel === 'whatsapp'
            ? ('whatsapp:' . ($creds['whatsapp_from'] ?? $wallet->sender_id ?? ''))
            : ($creds['from_number'] ?? $wallet->sender_id ?? '');

        if (!$sid || !$token || !$from) {
            return [
                'success' => false,
                'provider_message_id' => null,
                'error' => 'Twilio credentials (account_sid, auth_token, from_number) are incomplete.',
            ];
        }

        $to = $channel === 'whatsapp' ? "whatsapp:{$toPhone}" : $toPhone;

        $response = Http::withBasicAuth($sid, $token)
            ->asForm()
            ->timeout(10)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'From' => $from,
                'To' => $to,
                'Body' => $message,
            ]);

        if ($response->successful()) {
            return [
                'success' => true,
                'provider_message_id' => $response->json('sid'),
                'error' => null,
            ];
        }

        return [
            'success' => false,
            'provider_message_id' => null,
            'error' => $response->json('message') ?? 'Twilio API error (' . $response->status() . ')',
        ];
    }
}
