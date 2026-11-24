<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, HasUuids, Notifiable, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'phone',
        'password',
        'role',
        'email_verified_at',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin' && is_null($this->tenant_id);
    }

    public function isSchoolAdmin(): bool
    {
        return $this->role === 'school_admin';
    }

    public function isParent(): bool
    {
        return $this->role === 'parent';
    }

    public function isAccountant(): bool
    {
        return $this->role === 'accountant';
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    public function guardian(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    /**
     * Get all children linked to this parent user
     */
    public function children(): \Illuminate\Database\Eloquent\Collection
    {
        if (!$this->isParent()) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        $guardian = $this->guardian;
        if (!$guardian) {
            $guardian = Guardian::where('tenant_id', $this->tenant_id)
                ->where(function ($q) {
                    $q->where('email', $this->email)
                      ->orWhere('user_id', $this->id);
                    if (!empty($this->phone)) {
                        $q->orWhere('phone', $this->phone);
                    }
                })
                ->first();
        }

        if (!$guardian) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        return $guardian->students()
            ->with(['currentEnrollment.schoolClass', 'currentEnrollment.section', 'guardians'])
            ->get();
    }
}
