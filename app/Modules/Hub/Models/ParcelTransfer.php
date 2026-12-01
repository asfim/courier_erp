<?php

namespace App\Modules\Hub\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParcelTransfer extends Model
{
    use Auditable, SoftDeletes;

    public const TYPES = [
        'branch_to_hub' => 'Branch to Hub',
        'hub_to_hub' => 'Hub to Hub',
        'hub_to_branch' => 'Hub to Destination Branch',
        'branch_to_branch' => 'Branch to Branch',
    ];

    public const STATUSES = [
        'draft' => 'Draft',
        'pending_approval' => 'Pending Approval',
        'approved' => 'Approved',
        'dispatched' => 'Dispatched (In Transit)',
        'partially_received' => 'Partially Received (Mismatch)',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'company_id',
        'transfer_number',
        'transfer_type',
        'from_branch_id',
        'from_hub_id',
        'to_branch_id',
        'to_hub_id',
        'vehicle_number',
        'driver_name',
        'driver_phone',
        'requested_by',
        'approved_by',
        'approved_at',
        'dispatched_by',
        'dispatched_at',
        'received_by',
        'received_at',
        'completed_at',
        'status',
        'expected_count',
        'received_count',
        'missing_count',
        'damaged_count',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'hubs';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function fromHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'from_hub_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function toHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'to_hub_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransferItem::class);
    }

    public function manifest(): HasOne
    {
        return $this->hasOne(Manifest::class);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasCompanyWideScope()) {
            return $query->where('company_id', $user->company_id ?? -1);
        }

        $branchIds = $user->accessibleBranchIds();
        $hubIds = Hub::query()->accessibleBy($user)->pluck('id')->all();

        return $query->where('company_id', $user->company_id ?? -1)
            ->where(function (Builder $sub) use ($branchIds, $hubIds): void {
                $bIds = $branchIds === [] ? [-1] : $branchIds;
                $hIds = $hubIds === [] ? [-1] : $hubIds;
                $sub->whereIn('from_branch_id', $bIds)
                    ->orWhereIn('to_branch_id', $bIds)
                    ->orWhereIn('from_hub_id', $hIds)
                    ->orWhereIn('to_hub_id', $hIds);
            });
    }
}
