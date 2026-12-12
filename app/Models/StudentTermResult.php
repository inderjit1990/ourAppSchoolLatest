<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentTermResult extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'exam_term_id',
        'student_id',
        'section_id',
        'total_max_marks',
        'total_obtained_marks',
        'overall_percentage',
        'overall_grade',
        'gpa',
        'class_rank',
        'attendance_days_present',
        'attendance_total_days',
        'result_status',
        'class_teacher_remark',
        'principal_remark',
        'compiled_at',
    ];

    protected $casts = [
        'total_max_marks' => 'decimal:2',
        'total_obtained_marks' => 'decimal:2',
        'overall_percentage' => 'decimal:2',
        'gpa' => 'decimal:2',
        'class_rank' => 'integer',
        'attendance_days_present' => 'integer',
        'attendance_total_days' => 'integer',
        'compiled_at' => 'datetime',
    ];

    public function term(): BelongsTo
    {
        return $this->belongsTo(ExamTerm::class, 'exam_term_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }
}
