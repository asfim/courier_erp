<?php

namespace App\Modules\Parcel\Models;

use App\Modules\Pricing\Models\MerchantPricing;
use App\Modules\Pricing\Models\PricingRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelCharge extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'parcel_id',
        'pricing_rule_id',
        'merchant_pricing_id',
        'pricing_zone',
        'base_weight_kg',
        'extra_weight_kg',
        'delivery_charge',
        'extra_weight_charge',
        'cod_charge',
        'fragile_charge',
        'express_charge',
        'packaging_charge',
        'insurance_charge',
        'remote_charge',
        'discount_amount',
        'promo_code',
        'total_charge',
        'merchant_net_payable',
        'pricing_snapshot_json',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'base_weight_kg' => 'decimal:3',
            'extra_weight_kg' => 'decimal:3',
            'delivery_charge' => 'decimal:2',
            'extra_weight_charge' => 'decimal:2',
            'cod_charge' => 'decimal:2',
            'fragile_charge' => 'decimal:2',
            'express_charge' => 'decimal:2',
            'packaging_charge' => 'decimal:2',
            'insurance_charge' => 'decimal:2',
            'remote_charge' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_charge' => 'decimal:2',
            'merchant_net_payable' => 'decimal:2',
            'pricing_snapshot_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function pricingRule(): BelongsTo
    {
        return $this->belongsTo(PricingRule::class);
    }

    public function merchantPricing(): BelongsTo
    {
        return $this->belongsTo(MerchantPricing::class);
    }
}
