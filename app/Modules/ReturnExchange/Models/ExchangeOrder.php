<?php

namespace App\Modules\ReturnExchange\Models;

use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExchangeOrder extends Model
{
    use Auditable;

    public const STATUSES = [
        'requested' => 'Requested',
        'approved' => 'Approved',
        'replacement_booked' => 'Replacement Dispatched / Booked',
        'completed' => 'Completed',
        'rejected' => 'Rejected',
    ];

    protected $fillable = [
        'company_id',
        'merchant_id',
        'customer_id',
        'return_request_id',
        'original_parcel_id',
        'replacement_parcel_id',
        'exchange_number',
        'exchange_reason',
        'replacement_description',
        'replacement_weight_kg',
        'cod_difference_amount',
        'exchange_charge',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'idempotency_key',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'replacement_weight_kg' => 'decimal:3',
            'cod_difference_amount' => 'decimal:2',
            'exchange_charge' => 'decimal:2',
            'approved_at' => 'datetime',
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

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }

    public function originalParcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class, 'original_parcel_id');
    }

    public function replacementParcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class, 'replacement_parcel_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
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
                $sub->where('created_by', $user->id);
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
            ->whereHas('originalParcel', fn ($pq) => $pq->where(function ($sub) use ($branchIds): void {
                $ids = $branchIds === [] ? [-1] : $branchIds;
                $sub->whereIn('origin_branch_id', $ids)->orWhereIn('destination_branch_id', $ids);
            }));
    }
}
