<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SchoolClass extends Model
{
    use HasFactory, HasUuids, BelongsToTenant, SoftDeletes;

    protected $table = 'school_classes';

    protected $fillable = [
        'tenant_id',
        'name',
        'numeric_order',
    ];

    protected $casts = [
        'numeric_order' => 'integer',
    ];

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'school_class_id')->orderBy('name');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'school_class_id');
    }

    public function students(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(
            Student::class,
            Enrollment::class,
            'school_class_id',
            'id',
            'id',
            'student_id'
        );
    }
}
