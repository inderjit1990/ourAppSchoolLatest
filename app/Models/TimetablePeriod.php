<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TimetablePeriod extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'name',
        'period_number',
        'start_time',
        'end_time',
        'is_break',
    ];

    protected $casts = [
        'period_number' => 'integer',
        'is_break' => 'boolean',
    ];

    public function slots(): HasMany
    {
        return $this->hasMany(TimetableSlot::class, 'timetable_period_id');
    }
}
