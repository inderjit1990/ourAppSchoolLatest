<?php

namespace App\Services\Sms;

use App\Jobs\SendSmsMessageJob;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\SmsCampaign;
use App\Models\SmsLog;
use App\Models\SmsTemplate;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\Tenant;
use App\Models\TenantSmsWallet;
use App\Models\User;
use App\Services\Sms\Drivers\CustomWebhookSmsDriver;
use App\Services\Sms\Drivers\LogSmsDriver;
use App\Services\Sms\Drivers\Msg91SmsDriver;
use App\Services\Sms\Drivers\SmsGatewayInterface;
use App\Services\Sms\Drivers\TwilioSmsDriver;
use App\Support\MoneyFormatter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MessagingService
{
    public function resolveDriver(string $provider): SmsGatewayInterface
    {
        return match ($provider) {
            'twilio' => new TwilioSmsDriver(),
            'msg91' => new Msg91SmsDriver(),
            'custom_webhook' => new CustomWebhookSmsDriver(),
            default => new LogSmsDriver(),
        };
    }

    /**
     * Calculate segments/credits for a message.
     * - WhatsApp: always 1 credit per message.
     * - SMS: 1 credit per 160 ASCII/GSM chars, or 1 credit per 70 Unicode chars.
     */
    public function calculateSegments(string $message, string $channel = 'sms'): int
    {
        if ($channel === 'whatsapp') {
            return 1;
        }

        $length = mb_strlen($message, 'UTF-8');
        if ($length === 0) {
            return 1;
        }

        $isUnicode = (bool) preg_match('/[^\x{0000}-\x{007F}]/u', $message);
        $perSegment = $isUnicode ? 70 : 160;

        return (int) max(1, ceil($length / $perSegment));
    }

    /**
     * Resolve recipient list with merge-tag variables for an audience type.
     *
     * @return array<int, array{phone: string, name: string, vars: array}>
     */
    public function resolveRecipients(Tenant $tenant, string $audienceType, array $filters = []): array
    {
        $schoolName = $tenant->school_name;
        $today = now()->format('Y-m-d');
        $recipients = [];

        if ($audienceType === 'all_parents' || $audienceType === 'specific_class' || $audienceType === 'specific_section') {
            $studentsQuery = Student::where('tenant_id', $tenant->id)
                ->where('status', 'active')
                ->with(['guardians', 'currentEnrollment.schoolClass', 'currentEnrollment.section']);

            if ($audienceType === 'specific_class' && !empty($filters['school_class_id'])) {
                $studentsQuery->whereHas('currentEnrollment', fn ($q) => $q->where('school_class_id', $filters['school_class_id']));
            } elseif ($audienceType === 'specific_section' && !empty($filters['section_id'])) {
                $studentsQuery->whereHas('currentEnrollment', fn ($q) => $q->where('section_id', $filters['section_id']));
            }

            $seenPhones = [];
            foreach ($studentsQuery->get() as $student) {
                $guardian = $student->guardians->firstWhere('pivot.is_primary_payer', true) ?? $student->guardians->first();
                if (!$guardian || empty($guardian->phone)) {
                    continue;
                }
                $phone = trim($guardian->phone);
                if (isset($seenPhones[$phone])) {
                    continue;
                }
                $seenPhones[$phone] = true;

                $enr = $student->currentEnrollment;
                $classSec = $enr ? trim(($enr->schoolClass?->name ?? '') . ($enr->section ? ' - ' . $enr->section->name : '')) : '';

                $recipients[] = [
                    'phone' => $phone,
                    'name' => $guardian->full_name,
                    'vars' => [
                        '{guardian_name}' => $guardian->full_name,
                        '{student_name}' => $student->full_name,
                        '{class_section}' => $classSec,
                        '{amount}' => '',
                        '{due_date}' => '',
                        '{date}' => $today,
                        '{school_name}' => $schoolName,
                    ],
                ];
            }
        } elseif ($audienceType === 'fee_defaulters') {
            $defaulters = StudentFeeLedger::where('tenant_id', $tenant->id)
                ->whereIn('status', ['unpaid', 'partial'])
                ->whereRaw('net_payable_amount > paid_amount')
                ->with(['student.guardians', 'student.currentEnrollment.schoolClass', 'student.currentEnrollment.section'])
                ->get()
                ->groupBy('student_id');

            foreach ($defaulters as $studentLedgers) {
                $student = $studentLedgers->first()->student;
                if (!$student || $student->status !== 'active') {
                    continue;
                }
                $guardian = $student->guardians->firstWhere('pivot.is_primary_payer', true) ?? $student->guardians->first();
                if (!$guardian || empty($guardian->phone)) {
                    continue;
                }

                $totalDueMinor = $studentLedgers->sum(fn ($l) => max(0, $l->net_payable_amount - $l->paid_amount));
                if ($totalDueMinor <= 0) {
                    continue;
                }

                $earliestDue = $studentLedgers->sortBy('due_date')->first()?->due_date?->format('Y-m-d') ?? $today;
                $enr = $student->currentEnrollment;
                $classSec = $enr ? trim(($enr->schoolClass?->name ?? '') . ($enr->section ? ' - ' . $enr->section->name : '')) : '';

                $recipients[] = [
                    'phone' => trim($guardian->phone),
                    'name' => $guardian->full_name,
                    'vars' => [
                        '{guardian_name}' => $guardian->full_name,
                        '{student_name}' => $student->full_name,
                        '{class_section}' => $classSec,
                        '{amount}' => MoneyFormatter::format($totalDueMinor, $tenant),
                        '{due_date}' => $earliestDue,
                        '{date}' => $today,
                        '{school_name}' => $schoolName,
                    ],
                ];
            }
        } elseif ($audienceType === 'all_staff') {
            $staff = User::where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->whereNotIn('role', ['parent', 'student'])
                ->whereNotNull('phone')
                ->get();

            foreach ($staff as $u) {
                if (trim((string) $u->phone) === '') {
                    continue;
                }
                $recipients[] = [
                    'phone' => trim($u->phone),
                    'name' => $u->name,
                    'vars' => [
                        '{guardian_name}' => $u->name,
                        '{student_name}' => $u->name,
                        '{class_section}' => '',
                        '{amount}' => '',
                        '{due_date}' => '',
                        '{date}' => $today,
                        '{school_name}' => $schoolName,
                    ],
                ];
            }
        } elseif ($audienceType === 'custom_numbers') {
            $raw = (string) ($filters['custom_numbers'] ?? '');
            $parts = preg_split('/[\r\n,;]+/', $raw) ?: [];
            foreach (array_unique(array_filter(array_map('trim', $parts))) as $phone) {
                $recipients[] = [
                    'phone' => $phone,
                    'name' => $phone,
                    'vars' => [
                        '{guardian_name}' => 'Parent',
                        '{student_name}' => 'Student',
                        '{class_section}' => '',
                        '{amount}' => '',
                        '{due_date}' => '',
                        '{date}' => $today,
                        '{school_name}' => $schoolName,
                    ],
                ];
            }
        }

        return $recipients;
    }

    /**
     * Atomically lock wallet, verify balance, deduct credits, create campaign + logs, and dispatch jobs.
     */
    public function sendCampaign(Tenant $tenant, User $actor, array $payload): SmsCampaign
    {
        $channel = $payload['channel'];
        $audienceType = $payload['audience_type'];
        $filters = $payload['audience_filters'] ?? [];
        $templateBody = (string) $payload['message_body'];
        $templateId = $payload['sms_template_id'] ?? null;

        $template = $templateId ? SmsTemplate::where('tenant_id', $tenant->id)->find($templateId) : null;
        $dltTemplateId = $template?->dlt_template_id;

        $recipients = $this->resolveRecipients($tenant, $audienceType, $filters);
        if (empty($recipients)) {
            throw ValidationException::withMessages([
                'audience_type' => 'No recipients with valid phone numbers found for the selected audience.',
            ]);
        }

        $preparedLogs = [];
        $totalCreditsRequired = 0;

        foreach ($recipients as $r) {
            $rendered = strtr($templateBody, $r['vars']);
            $segments = $this->calculateSegments($rendered, $channel);
            $totalCreditsRequired += $segments;

            $preparedLogs[] = [
                'phone' => $r['phone'],
                'name' => $r['name'],
                'message' => $rendered,
                'segments' => $segments,
            ];
        }

        $campaign = null;
        $logIds = [];

        DB::transaction(function () use ($tenant, $actor, $template, $channel, $audienceType, $filters, $preparedLogs, $totalCreditsRequired, &$campaign, &$logIds) {
            $wallet = TenantSmsWallet::where('tenant_id', $tenant->id)->lockForUpdate()->first();
            if (!$wallet) {
                $wallet = TenantSmsWallet::create([
                    'tenant_id' => $tenant->id,
                    'sms_balance' => 0,
                    'whatsapp_balance' => 0,
                    'active_provider' => 'log',
                ]);
            }

            $balanceCol = $channel === 'whatsapp' ? 'whatsapp_balance' : 'sms_balance';
            $available = (int) $wallet->{$balanceCol};

            if ($available < $totalCreditsRequired) {
                throw ValidationException::withMessages([
                    'credits' => "Insufficient {$channel} credits. Required: {$totalCreditsRequired}, Available: {$available}. Please top up your wallet.",
                ]);
            }

            $wallet->decrement($balanceCol, $totalCreditsRequired);

            $campaign = SmsCampaign::create([
                'tenant_id' => $tenant->id,
                'created_by' => $actor->id,
                'sms_template_id' => $template?->id,
                'channel' => $channel,
                'audience_type' => $audienceType,
                'audience_filters' => $filters,
                'total_recipients' => count($preparedLogs),
                'sent_count' => 0,
                'failed_count' => 0,
                'credits_deducted' => $totalCreditsRequired,
                'status' => 'processing',
            ]);

            foreach ($preparedLogs as $item) {
                $log = SmsLog::create([
                    'tenant_id' => $tenant->id,
                    'sms_campaign_id' => $campaign->id,
                    'recipient_phone' => $item['phone'],
                    'recipient_name' => $item['name'],
                    'channel' => $channel,
                    'message_body' => $item['message'],
                    'segments_count' => $item['segments'],
                    'credits_used' => $item['segments'],
                    'status' => 'queued',
                ]);
                $logIds[] = $log->id;
            }
        });

        foreach ($logIds as $logId) {
            SendSmsMessageJob::dispatch($logId, $dltTemplateId);
        }

        return $campaign->fresh();
    }

    /**
     * Send a single transactional SMS/WhatsApp message (e.g., Absence Alert) using wallet credits.
     */
    public function sendTransactional(
        Tenant $tenant,
        string $toPhone,
        ?string $recipientName,
        string $message,
        string $channel = 'sms',
        ?string $dltTemplateId = null
    ): SmsLog {
        $segments = $this->calculateSegments($message, $channel);
        $log = null;

        DB::transaction(function () use ($tenant, $toPhone, $recipientName, $message, $channel, $segments, &$log) {
            $wallet = TenantSmsWallet::where('tenant_id', $tenant->id)->lockForUpdate()->first();
            $balanceCol = $channel === 'whatsapp' ? 'whatsapp_balance' : 'sms_balance';

            if (!$wallet || $wallet->{$balanceCol} < $segments) {
                throw ValidationException::withMessages([
                    'credits' => "Insufficient {$channel} credits for transactional send.",
                ]);
            }

            $wallet->decrement($balanceCol, $segments);

            $log = SmsLog::create([
                'tenant_id' => $tenant->id,
                'sms_campaign_id' => null,
                'recipient_phone' => $toPhone,
                'recipient_name' => $recipientName,
                'channel' => $channel,
                'message_body' => $message,
                'segments_count' => $segments,
                'credits_used' => $segments,
                'status' => 'queued',
            ]);
        });

        $this->deliverLog($log, $dltTemplateId);

        return $log->fresh();
    }

    /**
     * Deliver a single SmsLog through the tenant's active driver, refunding credits on permanent failure.
     */
    public function deliverLog(SmsLog $log, ?string $dltTemplateId = null): void
    {
        $wallet = TenantSmsWallet::withoutGlobalScopes()->where('tenant_id', $log->tenant_id)->first();
        if (!$wallet) {
            $log->update(['status' => 'failed', 'error_message' => 'Tenant SMS wallet not found.']);
            return;
        }

        $driver = $this->resolveDriver($wallet->active_provider);

        try {
            $result = $driver->send($log->recipient_phone, $log->message_body, $log->channel, $wallet, [
                'dlt_template_id' => $dltTemplateId,
            ]);
        } catch (\Throwable $e) {
            $result = [
                'success' => false,
                'provider_message_id' => null,
                'error' => $e->getMessage(),
            ];
        }

        if ($result['success']) {
            $log->update([
                'status' => 'sent',
                'provider_message_id' => $result['provider_message_id'],
                'sent_at' => now(),
            ]);

            if ($log->sms_campaign_id) {
                SmsCampaign::withoutGlobalScopes()->where('id', $log->sms_campaign_id)->increment('sent_count');
            }
        } else {
            $log->update([
                'status' => 'failed',
                'error_message' => substr((string) ($result['error'] ?? 'Unknown gateway error'), 0, 250),
            ]);

            // Refund credits automatically on permanent send failure
            $this->refundCredits($log->tenant_id, $log->channel, $log->credits_used);

            if ($log->sms_campaign_id) {
                SmsCampaign::withoutGlobalScopes()->where('id', $log->sms_campaign_id)->increment('failed_count');
            }
        }

        if ($log->sms_campaign_id) {
            $campaign = SmsCampaign::withoutGlobalScopes()->find($log->sms_campaign_id);
            if ($campaign && ($campaign->sent_count + $campaign->failed_count) >= $campaign->total_recipients) {
                $campaign->update([
                    'status' => $campaign->failed_count === $campaign->total_recipients ? 'failed' : 'completed',
                ]);
            }
        }
    }

    public function refundCredits(string $tenantId, string $channel, int $credits): void
    {
        if ($credits <= 0) {
            return;
        }

        DB::transaction(function () use ($tenantId, $channel, $credits) {
            $wallet = TenantSmsWallet::withoutGlobalScopes()->where('tenant_id', $tenantId)->lockForUpdate()->first();
            if ($wallet) {
                $col = $channel === 'whatsapp' ? 'whatsapp_balance' : 'sms_balance';
                $wallet->increment($col, $credits);
            }
        });
    }

    /**
     * Super-Admin Credit Top-Up with Audit Logging.
     */
    public function topUpCredits(Tenant $tenant, int $smsCredits, int $whatsappCredits, ?User $actor = null, string $reason = 'Super-Admin Credit Top-Up'): TenantSmsWallet
    {
        return DB::transaction(function () use ($tenant, $smsCredits, $whatsappCredits, $actor, $reason) {
            $wallet = TenantSmsWallet::withoutGlobalScopes()->where('tenant_id', $tenant->id)->lockForUpdate()->first();
            if (!$wallet) {
                $wallet = TenantSmsWallet::create([
                    'tenant_id' => $tenant->id,
                    'sms_balance' => 0,
                    'whatsapp_balance' => 0,
                    'active_provider' => 'log',
                ]);
            }

            $old = ['sms_balance' => $wallet->sms_balance, 'whatsapp_balance' => $wallet->whatsapp_balance];

            if ($smsCredits > 0) {
                $wallet->increment('sms_balance', $smsCredits);
            }
            if ($whatsappCredits > 0) {
                $wallet->increment('whatsapp_balance', $whatsappCredits);
            }

            $wallet->refresh();

            AuditLog::log(
                event: 'tenant.sms_credits_topped_up',
                auditable: $wallet,
                oldValues: $old,
                newValues: [
                    'sms_added' => $smsCredits,
                    'whatsapp_added' => $whatsappCredits,
                    'sms_balance' => $wallet->sms_balance,
                    'whatsapp_balance' => $wallet->whatsapp_balance,
                    'reason' => $reason,
                ],
                tenantId: $tenant->id,
                userId: $actor?->id ?? auth()->id()
            );

            return $wallet;
        });
    }
}
