<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'plan_id',
        'school_name',
        'subdomain',
        'custom_domain',
        'custom_domain_verified',
        'logo_path',
        'primary_color',
        'status',
        'trial_ends_at',
        'subscription_ends_at',
        'settings',
    ];

    protected $casts = [
        'custom_domain_verified' => 'boolean',
        'trial_ends_at' => 'datetime',
        'subscription_ends_at' => 'datetime',
        'settings' => 'array',
    ];

    public function setSubdomainAttribute(?string $value): void
    {
        $this->attributes['subdomain'] = $value !== null ? strtolower(trim($value)) : null;
    }

    public function setCustomDomainAttribute(?string $value): void
    {
        $this->attributes['custom_domain'] = $value !== null ? strtolower(trim($value)) : null;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function academicYears(): HasMany
    {
        return $this->hasMany(AcademicYear::class);
    }

    public function currentAcademicYear()
    {
        return $this->hasOne(AcademicYear::class)->where('is_current', true);
    }

    public function schoolClasses(): HasMany
    {
        return $this->hasMany(SchoolClass::class)->orderBy('numeric_order');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function guardians(): HasMany
    {
        return $this->hasMany(Guardian::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function financeSettings()
    {
        return $this->hasOne(TenantFinanceSetting::class);
    }

    public function feeHeads(): HasMany
    {
        return $this->hasMany(FeeHead::class);
    }

    public function taxRates(): HasMany
    {
        return $this->hasMany(TaxRate::class);
    }

    public function fineRules(): HasMany
    {
        return $this->hasMany(FineRule::class);
    }

    public function feeStructures(): HasMany
    {
        return $this->hasMany(FeeStructure::class);
    }

    public function discountPolicies(): HasMany
    {
        return $this->hasMany(DiscountPolicy::class);
    }

    public function feeLedgers(): HasMany
    {
        return $this->hasMany(StudentFeeLedger::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isTrial(): bool
    {
        return $this->status === 'trial';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isPendingVerification(): bool
    {
        return $this->status === 'pending_verification';
    }

    public function hasValidSubscription(): bool
    {
        if ($this->isSuspended() || $this->isPendingVerification()) {
            return false;
        }

        if ($this->isTrial()) {
            return $this->trial_ends_at && $this->trial_ends_at->isFuture();
        }

        if ($this->isActive()) {
            return is_null($this->subscription_ends_at) || $this->subscription_ends_at->isFuture();
        }

        return false;
    }

    public function daysRemaining(): int
    {
        $expiry = $this->isTrial() ? $this->trial_ends_at : $this->subscription_ends_at;
        if (!$expiry || $expiry->isPast()) {
            return 0;
        }
        return (int) ceil(now()->diffInDays($expiry, false));
    }

    public function getDomainAttribute(): string
    {
        if ($this->custom_domain && $this->custom_domain_verified) {
            return $this->custom_domain;
        }
        return $this->subdomain . '.' . config('app.central_domain');
    }

    public function getUrlAttribute(): string
    {
        $scheme = app()->environment('production') ? 'https' : 'http';
        return "{$scheme}://" . $this->domain;
    }

    public function currency(): string
    {
        return $this->financeSettings?->currency_code
            ?? $this->settings['currency']
            ?? 'INR';
    }

    public function currencySymbol(): string
    {
        return $this->financeSettings?->currency_symbol
            ?? $this->settings['currency_symbol']
            ?? '₹';
    }

    public function currencyMinorUnits(): int
    {
        return $this->financeSettings?->currency_minor_units
            ?? 2;
    }

    public function timezone(): string
    {
        return $this->settings['timezone'] ?? 'UTC';
    }

    public function dateFormat(): string
    {
        return $this->settings['date_format'] ?? 'Y-m-d';
    }

    public function country(): string
    {
        return $this->settings['country'] ?? 'United States';
    }
}
