<?php

namespace App\Modules\ReturnExchange\Models;

use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturnRequest extends Model
{
    use Auditable;

    public const TYPES = [
        'full_return' => 'Full Return',
        'partial_return' => 'Partial Return',
        'exchange_return' => 'Exchange Return',
        'failed_delivery_rtm' => 'Failed Delivery RTM',
    ];

    public const REASONS = [
        'customer_refused' => 'Customer Refused Delivery',
        'wrong_item' => 'Wrong Item / Specification',
        'damaged' => 'Damaged Item',
        'defective' => 'Defective Product',
        'delivery_failed_rtm' => 'Undeliverable / Max Attempts Reached',
        'customer_cancelled' => 'Customer Cancelled Order',
        'other' => 'Other',
    ];

    public const STATUSES = [
        'requested' => 'Requested',
        'approved' => 'Approved',
        'in_transit' => 'Return in Transit',
        'returned_to_branch' => 'Received at Branch',
        'returned_to_merchant' => 'Returned to Merchant',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'parcel_id',
        'merchant_id',
        'customer_id',
        'requested_by',
        'approved_by',
        'assigned_agent_id',
        'return_number',
        'return_type',
        'reason_code',
        'reason_details',
        'return_charge',
        'charge_charged_to_wallet',
        'status',
        'pickup_address',
        'proof_photo_path',
        'merchant_confirmed_at',
        'merchant_confirmed_by',
        'requested_at',
        'approved_at',
        'dispatched_at',
        'returned_at',
        'rejection_reason',
        'idempotency_key',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'return_charge' => 'decimal:2',
            'charge_charged_to_wallet' => 'boolean',
            'merchant_confirmed_at' => 'datetime',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'returns';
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_agent_id');
    }

    public function merchantConfirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merchant_confirmed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('Merchant')) {
            return $query->where('merchant_id', $user->merchant?->id ?? -1);
        }

        if ($user->hasRole('Customer')) {
            $customerId = $user->customer?->id;

            return $query->where(function ($sub) use ($user, $customerId): void {
                $sub->where('requested_by', $user->id);
                if ($customerId) {
                    $sub->orWhere('customer_id', $customerId);
                }
            });
        }

        if ($user->hasCompanyWideScope()) {
            return $query->where('company_id', $user->company_id ?? -1);
        }

        $branchIds = $user->accessibleBranchIds();

        return $query->where('company_id', $user->company_id ?? -1)
            ->whereIn('branch_id', $branchIds === [] ? [-1] : $branchIds);
    }
}
