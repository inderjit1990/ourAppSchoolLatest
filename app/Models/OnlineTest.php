<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class OnlineTest extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'academic_year_id',
        'school_class_id',
        'section_id',
        'subject_id',
        'created_by',
        'title',
        'test_category',
        'instructions',
        'total_marks',
        'passing_marks',
        'duration_minutes',
        'starts_at',
        'ends_at',
        'max_attempts',
        'shuffle_questions',
        'shuffle_options',
        'show_results_immediately',
        'proctoring_enabled',
        'max_tab_switches',
        'status',
    ];

    protected $casts = [
        'total_marks' => 'decimal:2',
        'passing_marks' => 'decimal:2',
        'duration_minutes' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'max_attempts' => 'integer',
        'shuffle_questions' => 'boolean',
        'shuffle_options' => 'boolean',
        'show_results_immediately' => 'boolean',
        'proctoring_enabled' => 'boolean',
        'max_tab_switches' => 'integer',
    ];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'school_class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function testQuestions(): HasMany
    {
        return $this->hasMany(OnlineTestQuestion::class, 'online_test_id')->orderBy('order_index');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class, 'online_test_id');
    }

    public function hasSubjectiveQuestions(): bool
    {
        return $this->testQuestions()
            ->whereHas('question', fn ($q) => $q->whereIn('question_type', QuestionBank::SUBJECTIVE_TYPES))
            ->exists();
    }
}
