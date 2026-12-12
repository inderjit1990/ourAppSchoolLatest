<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionBank extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'question_bank';

    protected $fillable = [
        'tenant_id',
        'school_class_id',
        'subject_id',
        'syllabus_chapter_id',
        'created_by',
        'question_type',
        'difficulty',
        'question_text',
        'question_image_path',
        'options',
        'correct_answers',
        'explanation',
        'default_marks',
        'negative_marks',
    ];

    protected $casts = [
        'options' => 'array',
        'correct_answers' => 'array',
        'default_marks' => 'decimal:2',
        'negative_marks' => 'decimal:2',
    ];

    public const OBJECTIVE_TYPES = [
        'single_mcq',
        'multiple_mcq',
        'true_false',
        'fill_blank',
    ];

    public const SUBJECTIVE_TYPES = [
        'short_answer',
        'long_descriptive',
        'file_upload',
    ];

    public function isObjective(): bool
    {
        return in_array($this->question_type, self::OBJECTIVE_TYPES, true);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'school_class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function syllabusChapter(): BelongsTo
    {
        return $this->belongsTo(SyllabusChapter::class, 'syllabus_chapter_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function testQuestions(): HasMany
    {
        return $this->hasMany(OnlineTestQuestion::class, 'question_bank_id');
    }
}
