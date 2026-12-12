<?php

namespace App\Notifications;

use App\Models\AttendanceRecord;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StudentAbsentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public string $studentName;
    public string $guardianName;
    public string $classSection;
    public string $dateFormatted;
    public string $schoolName;
    public string $messageBody;

    public function __construct(
        public AttendanceRecord $record,
        string $guardianName,
        string $studentName,
        string $classSection,
        string $dateFormatted,
        string $schoolName,
        string $messageBody
    ) {
        $this->guardianName = $guardianName;
        $this->studentName = $studentName;
        $this->classSection = $classSection;
        $this->dateFormatted = $dateFormatted;
        $this->schoolName = $schoolName;
        $this->messageBody = $messageBody;

        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("Absence Alert: {$this->studentName} ({$this->dateFormatted}) — {$this->schoolName}")
            ->greeting("Dear {$this->guardianName},")
            ->line($this->messageBody)
            ->line('If this absence was planned or you have any questions, please contact the school office.');
    }
}
