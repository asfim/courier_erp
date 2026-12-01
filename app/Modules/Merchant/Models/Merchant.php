<?php

namespace App\Modules\Merchant\Models;

use App\Models\User;
use App\Modules\Location\Models\Area;
use App\Modules\Location\Models\District;
use App\Modules\Location\Models\Division;
use App\Modules\Location\Models\Upazila;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Settlement\Models\MerchantSettlement;
use App\Modules\Settlement\Models\MerchantWallet;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Merchant extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    public const BUSINESS_TYPES = [
        'ecommerce' => 'E-Commerce',
        'fcommerce' => 'F-Commerce / Social Seller',
        'retail' => 'Retail & Wholesale',
        'corporate' => 'Corporate / Enterprise',
        'other' => 'Other',
    ];

    public const SETTLEMENT_CYCLES = [
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'biweekly' => 'Bi-Weekly',
        'monthly' => 'Monthly',
        'manual' => 'Manual Request',
    ];

    public const STATUSES = [
        'pending' => 'Pending Approval',
        'active' => 'Active',
        'suspended' => 'Suspended',
        'rejected' => 'Rejected',
    ];

    protected $fillable = [
        'company_id',
        'assigned_branch_id',
        'user_id',
        'merchant_code',
        'business_name',
        'owner_name',
        'business_type',
        'phone',
        'alternative_phone',
        'email',
        'address',
        'division_id',
        'district_id',
        'upazila_id',
        'area_id',
        'bank_name',
        'bank_branch',
        'bank_account_name',
        'bank_account_number',
        'routing_number',
        'mobile_banking_provider',
        'mobile_banking_number',
        'settlement_cycle',
        'cod_charge_percent',
        'return_charge_percent',
        'default_inside_city_charge',
        'nid_number',
        'trade_license_number',
        'nid_document_path',
        'trade_license_path',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'cod_charge_percent' => 'decimal:2',
            'return_charge_percent' => 'decimal:2',
            'default_inside_city_charge' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'merchants';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function assignedBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'assigned_branch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function upazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(MerchantAddress::class);
    }

    public function parcels(): HasMany
    {
        return $this->hasMany(Parcel::class);
    }

    public function wallet(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MerchantWallet::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(MerchantSettlement::class);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('Merchant')) {
            return $query->where('user_id', $user->id);
        }

        if ($user->hasCompanyWideScope()) {
            return $query->where('company_id', $user->company_id ?? -1);
        }

        $branchIds = $user->accessibleBranchIds();

        return $query->where('company_id', $user->company_id ?? -1)
            ->whereIn('assigned_branch_id', $branchIds === [] ? [-1] : $branchIds);
    }
}
