<?php

namespace App\Services\Sms\Drivers;

use App\Models\TenantSmsWallet;

interface SmsGatewayInterface
{
    /**
     * @return array{success: bool, provider_message_id: ?string, error: ?string}
     */
    public function send(
        string $toPhone,
        string $message,
        string $channel,
        TenantSmsWallet $wallet,
        array $meta = []
    ): array;
}
