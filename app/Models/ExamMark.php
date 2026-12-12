<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamMark extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'exam_subject_config_id',
        'student_id',
        'theory_marks_obtained',
        'practical_marks_obtained',
        'total_marks_obtained',
        'attendance_status',
        'teacher_remark',
        'entered_by',
    ];

    protected $casts = [
        'theory_marks_obtained' => 'decimal:2',
        'practical_marks_obtained' => 'decimal:2',
        'total_marks_obtained' => 'decimal:2',
    ];

    public function subjectConfig(): BelongsTo
    {
        return $this->belongsTo(ExamSubjectConfig::class, 'exam_subject_config_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
}
