<?php

namespace App\Modules\Delivery\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DeliveryAssignment extends Model
{
    use Auditable;

    public const STATUSES = [
        'assigned' => 'Assigned',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'partial_delivered' => 'Partial Delivered',
        'failed' => 'Failed',
        'reattempt_scheduled' => 'Reattempt Scheduled',
        'reassigned' => 'Reassigned',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'parcel_id',
        'delivery_agent_id',
        'assigned_by',
        'assignment_number',
        'route_name',
        'delivery_area',
        'scheduled_date',
        'attempt_count',
        'is_active',
        'status',
        'otp_hash',
        'otp_issued_at',
        'otp_verified_at',
        'out_for_delivery_at',
        'completed_at',
        'delivery_commission',
        'notes',
    ];

    protected $hidden = ['otp_hash'];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'is_active' => 'boolean',
            'otp_issued_at' => 'datetime',
            'otp_verified_at' => 'datetime',
            'out_for_delivery_at' => 'datetime',
            'completed_at' => 'datetime',
            'delivery_commission' => 'decimal:2',
        ];
    }

    public function auditModule(): string
    {
        return 'deliveries';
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

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_agent_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(DeliveryAttempt::class)->orderBy('attempt_number');
    }

    public function proofOfDelivery(): HasOne
    {
        return $this->hasOne(ProofOfDelivery::class);
    }

    public function collections(): HasMany
    {
        return $this->hasMany(DeliveryCollection::class);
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
