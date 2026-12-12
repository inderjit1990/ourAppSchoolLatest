<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AbsenteeCatchupItem extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'catchup_pack_id',
        'subject_id',
        'item_type',
        'reference_id',
        'title',
        'is_acknowledged',
        'acknowledged_at',
    ];

    protected $casts = [
        'is_acknowledged' => 'boolean',
        'acknowledged_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function pack(): BelongsTo
    {
        return $this->belongsTo(AbsenteeCatchupPack::class, 'catchup_pack_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function doubts(): HasMany
    {
        return $this->hasMany(CatchupDoubt::class, 'catchup_item_id')->latest();
    }

    public function lectureNote(): BelongsTo
    {
        return $this->belongsTo(LectureNote::class, 'reference_id');
    }
}
