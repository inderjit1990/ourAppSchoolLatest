<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use HasFactory, HasUuids, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'admission_number',
        'first_name',
        'last_name',
        'dob',
        'gender',
        'blood_group',
        'status',
        'admission_date',
        'photo_path',
    ];

    protected $casts = [
        'dob' => 'date',
        'admission_date' => 'date',
    ];

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student')
            ->withPivot('is_primary_payer');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class)->latest();
    }

    public function currentEnrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class)
            ->whereHas('academicYear', fn ($q) => $q->where('is_current', true));
    }

    /**
     * Get siblings linked through any shared guardian.
     */
    public function siblings(): Collection
    {
        $guardianIds = $this->guardians->pluck('id');

        if ($guardianIds->isEmpty()) {
            return new Collection();
        }

        return self::where('id', '!=', $this->id)
            ->whereHas('guardians', function ($q) use ($guardianIds) {
                $q->whereIn('guardians.id', $guardianIds);
            })
            ->with(['currentEnrollment.schoolClass', 'currentEnrollment.section'])
            ->get();
    }

    public function feeLedgers(): HasMany
    {
        return $this->hasMany(StudentFeeLedger::class);
    }

    public function advanceWallet()
    {
        return $this->hasOne(StudentAdvanceWallet::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function payerSplits(): HasMany
    {
        return $this->hasMany(StudentPayerSplit::class);
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function catchupPacks(): HasMany
    {
        return $this->hasMany(AbsenteeCatchupPack::class)->latest('catchup_date');
    }

    public function advanceBalance(): int
    {
        return (int) ($this->advanceWallet()->value('balance') ?? 0);
    }
}
