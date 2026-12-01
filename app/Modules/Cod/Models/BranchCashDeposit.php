<?php

namespace App\Modules\Cod\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BranchCashDeposit extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'branch_id',
        'delivery_agent_id',
        'received_by',
        'verified_by',
        'deposit_number',
        'declared_amount',
        'verified_amount',
        'discrepancy_amount',
        'payment_reference',
        'status',
        'idempotency_key',
        'submitted_at',
        'verified_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'declared_amount' => 'decimal:2',
            'verified_amount' => 'decimal:2',
            'discrepancy_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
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

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_agent_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function codCollections(): HasMany
    {
        return $this->hasMany(CodCollection::class);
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
