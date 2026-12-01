<?php

namespace App\Modules\Settlement\Models;

use App\Modules\Parcel\Models\Parcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SettlementItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'merchant_settlement_id',
        'parcel_id',
        'cod_amount',
        'delivery_charge',
        'cod_charge',
        'other_charges',
        'net_amount',
    ];

    protected function casts(): array
    {
        return [
            'cod_amount' => 'decimal:2',
            'delivery_charge' => 'decimal:2',
            'cod_charge' => 'decimal:2',
            'other_charges' => 'decimal:2',
            'net_amount' => 'decimal:2',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(MerchantSettlement::class, 'merchant_settlement_id');
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }
}
