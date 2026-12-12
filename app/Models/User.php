<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasRolesAndPermissions;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, HasUuids, Notifiable, BelongsToTenant, HasRolesAndPermissions, SoftDeletes;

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

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value !== null ? strtolower(trim($value)) : null;
    }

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
        return $this->role === 'school_admin' || $this->hasRole('school_admin') || $this->hasRole('School Admin');
    }

    public function isParent(): bool
    {
        return $this->role === 'parent' || $this->hasRole('parent') || $this->hasRole('Parent');
    }

    public function isAccountant(): bool
    {
        return $this->role === 'accountant' || $this->hasRole('accountant') || $this->hasRole('Accountant');
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher' || $this->hasRole('teacher') || $this->hasRole('Teacher');
    }

    public function isStudent(): bool
    {
        return $this->role === 'student' || $this->hasRole('student') || $this->hasRole('Student');
    }

    public function student(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Student::class);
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
