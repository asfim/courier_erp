<?php

namespace App\Modules\Pickup\Models;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Merchant\Models\MerchantAddress;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class PickupRequest extends Model
{
    use Auditable, SoftDeletes;

    public const STATUSES = [
        'pending' => 'Pending Approval',
        'approved' => 'Approved',
        'assigned' => 'Agent Assigned',
        'in_progress' => 'Collection in Progress',
        'picked_up' => 'Picked Up',
        'received_at_branch' => 'Received at Origin Branch',
        'failed' => 'Pickup Failed',
        'cancelled' => 'Cancelled',
        'rejected' => 'Rejected',
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'merchant_id',
        'merchant_address_id',
        'requested_by',
        'request_number',
        'pickup_address',
        'pickup_area',
        'pickup_route',
        'contact_name',
        'contact_phone',
        'scheduled_date',
        'scheduled_time_slot',
        'estimated_parcel_count',
        'actual_parcel_count',
        'verified_weight_kg',
        'otp_hash',
        'otp_verified_at',
        'merchant_signature_path',
        'pickup_photo_path',
        'pickup_commission',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'failure_reason',
        'notes',
    ];

    protected $hidden = [
        'otp_hash',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'verified_weight_kg' => 'decimal:3',
            'pickup_commission' => 'decimal:2',
            'otp_verified_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'pickups';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function merchantAddress(): BelongsTo
    {
        return $this->belongsTo(MerchantAddress::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(PickupAssignment::class);
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(PickupAssignment::class)->whereIn('status', ['assigned', 'accepted'])->latestOfMany();
    }

    public function histories(): HasMany
    {
        return $this->hasMany(PickupHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function parcels(): BelongsToMany
    {
        return $this->belongsToMany(Parcel::class, 'pickup_request_parcels')
            ->withPivot(['verified_weight_kg', 'scanned_at']);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('Merchant')) {
            return $query->where('merchant_id', $user->merchant?->id ?? -1);
        }

        if ($user->hasRole('Pickup Agent')) {
            return $query->whereHas('assignments', fn ($a) => $a->where('pickup_agent_id', $user->id));
        }

        if ($user->hasCompanyWideScope()) {
            return $query->where('company_id', $user->company_id ?? -1);
        }

        $branchIds = $user->accessibleBranchIds();

        return $query->where('company_id', $user->company_id ?? -1)
            ->whereIn('branch_id', $branchIds === [] ? [-1] : $branchIds);
    }
}
