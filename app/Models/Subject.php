<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends Model
{
    use HasFactory, HasUuids, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'type',
        'color_hex',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(SyllabusChapter::class)->orderBy('chapter_number');
    }

    public function lectureNotes(): HasMany
    {
        return $this->hasMany(LectureNote::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(SectionSubjectTeacher::class);
    }
}
