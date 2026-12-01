<?php

namespace App\Modules\Cod\Models;

use App\Models\User;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CodCollection extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'branch_id',
        'parcel_id',
        'merchant_id',
        'delivery_assignment_id',
        'delivery_collection_id',
        'delivery_agent_id',
        'branch_cash_deposit_id',
        'collection_number',
        'expected_amount',
        'collected_amount',
        'adjusted_amount',
        'collection_type',
        'reconciliation_status',
        'collected_at',
        'reconciled_by',
        'reconciled_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'decimal:2',
            'collected_amount' => 'decimal:2',
            'adjusted_amount' => 'decimal:2',
            'collected_at' => 'datetime',
            'reconciled_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'cod';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DeliveryAssignment::class, 'delivery_assignment_id');
    }

    public function deliveryCollection(): BelongsTo
    {
        return $this->belongsTo(DeliveryCollection::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_agent_id');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(BranchCashDeposit::class, 'branch_cash_deposit_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(CodAdjustment::class);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('Delivery Man')) {
            return $query->where('delivery_agent_id', $user->id);
        }

        if ($user->hasCompanyWideScope()) {
            return $query->where('company_id', $user->company_id ?? -1);
        }

        $branchIds = $user->accessibleBranchIds();

        return $query->where('company_id', $user->company_id ?? -1)
            ->whereIn('branch_id', $branchIds === [] ? [-1] : $branchIds);
    }
}
