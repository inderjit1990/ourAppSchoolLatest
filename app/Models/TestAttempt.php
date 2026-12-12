<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestAttempt extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'online_test_id',
        'student_id',
        'attempt_number',
        'started_at',
        'expires_at',
        'submitted_at',
        'status',
        'total_score',
        'percentage',
        'is_passed',
        'tab_switch_count',
        'ip_address',
        'evaluated_by',
        'evaluated_at',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'started_at' => 'datetime',
        'expires_at' => 'datetime',
        'submitted_at' => 'datetime',
        'total_score' => 'decimal:2',
        'percentage' => 'decimal:2',
        'is_passed' => 'boolean',
        'tab_switch_count' => 'integer',
        'evaluated_at' => 'datetime',
    ];

    public function test(): BelongsTo
    {
        return $this->belongsTo(OnlineTest::class, 'online_test_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(TestAttemptAnswer::class, 'test_attempt_id');
    }

    public function isFinished(): bool
    {
        return $this->status !== 'in_progress';
    }
}
