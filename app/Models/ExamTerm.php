<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamTerm extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'academic_year_id',
        'grading_scale_id',
        'name',
        'result_published_at',
        'is_published',
    ];

    protected $casts = [
        'result_published_at' => 'datetime',
        'is_published' => 'boolean',
    ];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function gradingScale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id');
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'exam_term_id')->orderBy('start_date');
    }

    public function results(): HasMany
    {
        return $this->hasMany(StudentTermResult::class, 'exam_term_id');
    }
}
