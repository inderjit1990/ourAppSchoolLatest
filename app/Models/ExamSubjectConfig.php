<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamSubjectConfig extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'exam_id',
        'school_class_id',
        'subject_id',
        'max_theory_marks',
        'max_practical_marks',
        'total_max_marks',
        'passing_marks',
        'exam_date',
    ];

    protected $casts = [
        'max_theory_marks' => 'decimal:2',
        'max_practical_marks' => 'decimal:2',
        'total_max_marks' => 'decimal:2',
        'passing_marks' => 'decimal:2',
        'exam_date' => 'date',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'school_class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(ExamMark::class, 'exam_subject_config_id');
    }
}
