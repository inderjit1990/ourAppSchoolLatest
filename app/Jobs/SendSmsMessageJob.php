<?php

namespace App\Jobs;

use App\Models\SmsLog;
use App\Services\Sms\MessagingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendSmsMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public string $smsLogId,
        public ?string $dltTemplateId = null
    ) {
        $this->afterCommit();
    }

    public function handle(MessagingService $messaging): void
    {
        $log = SmsLog::withoutGlobalScopes()->find($this->smsLogId);
        if (!$log || $log->status !== 'queued') {
            return;
        }

        $messaging->deliverLog($log, $this->dltTemplateId);
    }
}
