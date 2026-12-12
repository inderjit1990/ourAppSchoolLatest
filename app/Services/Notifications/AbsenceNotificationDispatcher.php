<?php

namespace App\Services\Notifications;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Tenant;
use App\Models\TenantNotificationSetting;
use App\Notifications\StudentAbsentNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AbsenceNotificationDispatcher
{
    /**
     * Dispatch queued email & webhook alerts for any newly marked absent students
     * in the given AttendanceSession that have not been notified yet.
     */
    public function dispatchForSession(AttendanceSession $session): int
    {
        $tenant = $session->tenant ?? Tenant::findOrFail($session->tenant_id);
        $settings = TenantNotificationSetting::forTenant($tenant);

        $unnotifiedRecords = AttendanceRecord::where('attendance_session_id', $session->id)
            ->where('status', 'absent')
            ->whereNull('notified_at')
            ->with(['student.guardians', 'session.schoolClass', 'session.section'])
            ->get();

        if ($unnotifiedRecords->isEmpty()) {
            return 0;
        }

        $classSection = trim(
            ($session->schoolClass?->name ?? '') .
            ($session->section ? ' - ' . $session->section->name : '')
        );
        $dateFormatted = $session->attendance_date->format('Y-m-d');
        $template = $settings->absence_template ?: TenantNotificationSetting::DEFAULT_ABSENCE_TEMPLATE;

        $dispatchedCount = 0;

        foreach ($unnotifiedRecords as $record) {
            $student = $record->student;
            if (!$student) {
                continue;
            }

            // Order guardians with primary payer first
            $guardians = $student->guardians
                ->sortByDesc(fn ($g) => (bool) ($g->pivot->is_primary_payer ?? false))
                ->values();

            if ($guardians->isEmpty()) {
                $record->update(['notification_status' => 'skipped']);
                continue;
            }

            if (!$settings->enable_absence_email && (!$settings->enable_absence_sms_webhook || empty($settings->sms_webhook_url))) {
                $record->update(['notification_status' => 'skipped']);
                continue;
            }

            $sentAny = false;
            $failedAny = false;

            foreach ($guardians as $guardian) {
                $renderedMessage = strtr($template, [
                    '{guardian_name}' => $guardian->full_name,
                    '{student_name}' => $student->full_name,
                    '{class_section}' => $classSection,
                    '{date}' => $dateFormatted,
                    '{school_name}' => $tenant->school_name,
                ]);

                // 1. Queued Email Channel
                if ($settings->enable_absence_email && !empty($guardian->email)) {
                    try {
                        $guardian->notify(new StudentAbsentNotification(
                            record: $record,
                            guardianName: $guardian->full_name,
                            studentName: $student->full_name,
                            classSection: $classSection,
                            dateFormatted: $dateFormatted,
                            schoolName: $tenant->school_name,
                            messageBody: $renderedMessage
                        ));
                        $sentAny = true;
                    } catch (\Throwable $e) {
                        $failedAny = true;
                        Log::error('Absence email dispatch failed', [
                            'record_id' => $record->id,
                            'guardian_id' => $guardian->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                // 2. SMS Wallet / Pluggable Webhook Channel
                if ($settings->enable_absence_sms_webhook && !empty($guardian->phone)) {
                    $smsWallet = \App\Models\TenantSmsWallet::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first();
                    if ($smsWallet && $smsWallet->sms_balance > 0) {
                        try {
                            $log = app(\App\Services\Sms\MessagingService::class)->sendTransactional(
                                tenant: $tenant,
                                toPhone: $guardian->phone,
                                recipientName: $guardian->full_name,
                                message: $renderedMessage,
                                channel: 'sms'
                            );
                            if ($log->status === 'sent') {
                                $sentAny = true;
                            } else {
                                $failedAny = true;
                            }
                        } catch (\Throwable $e) {
                            $failedAny = true;
                            Log::error('Absence SMS wallet dispatch failed', [
                                'record_id' => $record->id,
                                'guardian_id' => $guardian->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    } elseif (!empty($settings->sms_webhook_url)) {
                        $payload = [
                            'student_name' => $student->full_name,
                            'admission_number' => $student->admission_number,
                            'class_section' => $classSection,
                            'date' => $dateFormatted,
                            'guardian_phone' => $guardian->phone,
                            'message' => $renderedMessage,
                        ];

                        $secret = (string) ($settings->sms_webhook_secret ?? '');
                        $signature = hash_hmac('sha256', json_encode($payload), $secret);

                        try {
                            $response = Http::timeout(5)
                                ->withHeaders(['X-Webhook-Signature' => $signature])
                                ->post($settings->sms_webhook_url, $payload);

                            if ($response->successful()) {
                                $sentAny = true;
                            } else {
                                $failedAny = true;
                            }
                        } catch (\Throwable $e) {
                            $failedAny = true;
                            Log::error('Absence webhook dispatch failed', [
                                'record_id' => $record->id,
                                'guardian_id' => $guardian->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                }
            }

            if ($sentAny) {
                $record->update([
                    'notified_at' => now(),
                    'notification_status' => 'sent',
                ]);
                $dispatchedCount++;
            } elseif ($failedAny) {
                $record->update([
                    'notification_status' => 'failed',
                ]);
            } else {
                $record->update([
                    'notification_status' => 'skipped',
                ]);
            }
        }

        return $dispatchedCount;
    }
}
