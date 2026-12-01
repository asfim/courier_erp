<?php

namespace App\Modules\Pricing\Models;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantPricing extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'merchant_id',
        'zone_type',
        'booking_type',
        'parcel_category',
        'base_charge',
        'extra_kg_charge',
        'cod_charge_percent',
        'fragile_charge',
        'express_charge',
        'remote_charge',
        'discount_percent',
        'effective_from',
        'effective_to',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'base_charge' => 'decimal:2',
            'extra_kg_charge' => 'decimal:2',
            'cod_charge_percent' => 'decimal:2',
            'fragile_charge' => 'decimal:2',
            'express_charge' => 'decimal:2',
            'remote_charge' => 'decimal:2',
            'discount_percent' => 'decimal:2',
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

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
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
