<?php

namespace App\Modules\Cod\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodAdjustment extends Model
{
    protected $fillable = [
        'company_id',
        'cod_collection_id',
        'adjustment_type',
        'amount',
        'reason',
        'created_by',
        'approved_by',
        'status',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function codCollection(): BelongsTo
    {
        return $this->belongsTo(CodCollection::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
