<?php

namespace App\Modules\Parcel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelItem extends Model
{
    protected $fillable = [
        'parcel_id',
        'item_name',
        'sku',
        'quantity',
        'unit_weight_kg',
        'unit_value',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_weight_kg' => 'decimal:3',
            'unit_value' => 'decimal:2',
        ];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }
}
