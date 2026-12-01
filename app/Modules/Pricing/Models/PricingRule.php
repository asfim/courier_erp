<?php

namespace App\Modules\Pricing\Models;

use App\Models\User;
use App\Modules\Location\Models\DeliveryZone;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRule extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'branch_id',
        'delivery_zone_id',
        'zone_type',
        'name',
        'code',
        'booking_type',
        'parcel_category',
        'min_weight_kg',
        'max_weight_kg',
        'base_weight_kg',
        'base_charge',
        'extra_kg_charge',
        'cod_charge_percent',
        'fragile_charge',
        'express_charge',
        'packaging_charge',
        'insurance_percent',
        'remote_charge',
        'priority',
        'effective_from',
        'effective_to',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'min_weight_kg' => 'decimal:3',
            'max_weight_kg' => 'decimal:3',
            'base_weight_kg' => 'decimal:3',
            'base_charge' => 'decimal:2',
            'extra_kg_charge' => 'decimal:2',
            'cod_charge_percent' => 'decimal:2',
            'fragile_charge' => 'decimal:2',
            'express_charge' => 'decimal:2',
            'packaging_charge' => 'decimal:2',
            'insurance_percent' => 'decimal:2',
            'remote_charge' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function auditModule(): string
    {
        return 'pricing';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where('company_id', $user->company_id ?? -1);
    }
}
