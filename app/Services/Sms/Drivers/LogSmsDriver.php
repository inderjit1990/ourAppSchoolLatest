<?php

namespace App\Services\Sms\Drivers;

use App\Models\TenantSmsWallet;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LogSmsDriver implements SmsGatewayInterface
{
    public function send(
        string $toPhone,
        string $message,
        string $channel,
        TenantSmsWallet $wallet,
        array $meta = []
    ): array {
        $msgId = 'log_' . Str::uuid()->toString();

        Log::info('[LogSmsDriver] Message dispatched', [
            'tenant_id' => $wallet->tenant_id,
            'channel' => $channel,
            'to' => $toPhone,
            'sender_id' => $wallet->sender_id,
            'message' => $message,
            'provider_message_id' => $msgId,
        ]);

        return [
            'success' => true,
            'provider_message_id' => $msgId,
            'error' => null,
        ];
    }
}
