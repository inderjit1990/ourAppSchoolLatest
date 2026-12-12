<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlineTestQuestion extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'online_test_id',
        'question_bank_id',
        'order_index',
        'marks',
        'negative_marks',
    ];

    protected $casts = [
        'order_index' => 'integer',
        'marks' => 'decimal:2',
        'negative_marks' => 'decimal:2',
    ];

    public function test(): BelongsTo
    {
        return $this->belongsTo(OnlineTest::class, 'online_test_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'question_bank_id');
    }
}
