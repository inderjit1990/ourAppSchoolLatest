<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherWorkload extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'teacher_id',
        'employee_code',
        'designation',
        'max_periods_per_day',
        'max_periods_per_week',
        'qualified_subject_ids',
    ];

    protected $casts = [
        'max_periods_per_day' => 'integer',
        'max_periods_per_week' => 'integer',
        'qualified_subject_ids' => 'array',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}
