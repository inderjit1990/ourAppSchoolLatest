<?php

namespace App\Notifications;

use App\Models\TeacherSubstitution;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TeacherSubstitutionAssignedNotification extends Notification
{
    use Queueable;

    public function __construct(public TeacherSubstitution $substitution)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $slot = $this->substitution->slot;

        return [
            'title' => 'Proxy Class Assigned',
            'substitution_id' => $this->substitution->id,
            'date' => $this->substitution->substitution_date?->toDateString(),
            'period' => $slot?->period?->name,
            'class_section' => trim(($slot?->schoolClass?->name ?? '') . ' ' . ($slot?->section?->name ?? '')),
            'subject' => $slot?->subject?->name,
            'absent_teacher' => $this->substitution->absentTeacher?->name,
        ];
    }
}
