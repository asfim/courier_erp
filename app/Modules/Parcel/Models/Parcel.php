<?php

namespace App\Modules\Parcel\Models;

use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Models\DeliveryAttempt;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Delivery\Models\ProofOfDelivery;
use App\Modules\Hub\Models\Hub;
use App\Modules\Location\Models\Area;
use App\Modules\Location\Models\District;
use App\Modules\Location\Models\Division;
use App\Modules\Location\Models\Upazila;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Parcel extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    public const CATEGORIES = [
        'regular' => 'Regular / General',
        'document' => 'Document',
        'electronics' => 'Electronics',
        'fashion' => 'Fashion & Apparel',
        'fragile' => 'Fragile',
        'perishable' => 'Perishable',
        'grocery' => 'Grocery',
        'other' => 'Other',
    ];

    public const BOOKING_TYPES = [
        'regular' => 'Regular',
        'express' => 'Express',
        'same_day' => 'Same Day',
        'next_day' => 'Next Day',
        'scheduled' => 'Scheduled',
        'exchange' => 'Exchange',
        'return' => 'Return',
    ];

    public const PAYMENT_TYPES = [
        'cod' => 'Cash on Delivery (COD)',
        'prepaid' => 'Prepaid',
        'merchant_paid' => 'Merchant Paid',
        'partial_paid' => 'Partial Paid',
    ];

    protected $fillable = [
        'company_id',
        'origin_branch_id',
        'destination_branch_id',
        'current_branch_id',
        'current_hub_id',
        'merchant_id',
        'customer_id',
        'booked_by',
        'tracking_number',
        'invoice_number',
        'booking_source',
        'parcel_category',
        'booking_type',
        'payment_type',
        'sender_name',
        'sender_phone',
        'sender_alt_phone',
        'sender_address',
        'sender_division_id',
        'sender_district_id',
        'sender_upazila_id',
        'sender_area_id',
        'receiver_name',
        'receiver_phone',
        'receiver_alt_phone',
        'receiver_address',
        'receiver_division_id',
        'receiver_district_id',
        'receiver_upazila_id',
        'receiver_area_id',
        'receiver_landmark',
        'product_description',
        'quantity',
        'weight_kg',
        'product_value',
        'cod_amount',
        'prepaid_amount',
        'is_fragile',
        'special_instructions',
        'image_path',
        'current_status',
        'approval_status',
        'approved_by',
        'approved_at',
        'scheduled_delivery_date',
        'cancelled_at',
        'cancellation_reason',
        'delivered_at',
        'idempotency_key',
        'original_parcel_id',
    ];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'decimal:3',
            'product_value' => 'decimal:2',
            'cod_amount' => 'decimal:2',
            'prepaid_amount' => 'decimal:2',
            'is_fragile' => 'boolean',
            'approved_at' => 'datetime',
            'scheduled_delivery_date' => 'date',
            'cancelled_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'parcels';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function originBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'origin_branch_id');
    }

    public function destinationBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'destination_branch_id');
    }

    public function currentBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'current_branch_id');
    }

    public function currentHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'current_hub_id');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(ParcelScan::class)->orderByDesc('scanned_at');
    }

    public function deliveryAssignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class);
    }

    public function activeDeliveryAssignment(): HasOne
    {
        return $this->hasOne(DeliveryAssignment::class)->where('is_active', true)->latestOfMany();
    }

    public function deliveryAttempts(): HasMany
    {
        return $this->hasMany(DeliveryAttempt::class)->orderBy('attempt_number');
    }

    public function proofOfDelivery(): HasOne
    {
        return $this->hasOne(ProofOfDelivery::class)->latestOfMany();
    }

    public function deliveryCollections(): HasMany
    {
        return $this->hasMany(DeliveryCollection::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function booker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function senderDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'sender_division_id');
    }

    public function senderDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'sender_district_id');
    }

    public function senderUpazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class, 'sender_upazila_id');
    }

    public function senderArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'sender_area_id');
    }

    public function receiverDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'receiver_division_id');
    }

    public function receiverDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'receiver_district_id');
    }

    public function receiverUpazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class, 'receiver_upazila_id');
    }

    public function receiverArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'receiver_area_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ParcelItem::class);
    }

    public function charge(): HasOne
    {
        return $this->hasOne(ParcelCharge::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ParcelStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ParcelDocument::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->current_status, ['Booking Created', 'Pickup Requested', 'On Hold'], true);
    }

    public function isCancellable(): bool
    {
        return ! in_array($this->current_status, [
            'Out for Delivery',
            'Delivered',
            'Partial Delivered',
            'Return in Transit',
            'Returned to Merchant',
            'Cancelled',
        ], true);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('Merchant')) {
            $merchantId = $user->merchant?->id ?? -1;

            return $query->where('merchant_id', $merchantId);
        }

        if ($user->hasRole('Customer')) {
            $customerId = $user->customer?->id ?? -1;

            return $query->where('customer_id', $customerId);
        }

        if ($user->hasRole('Delivery Man')) {
            return $query->whereHas('deliveryAssignments', fn (Builder $da) => $da->where('delivery_agent_id', $user->id));
        }

        if ($user->hasCompanyWideScope()) {
            return $query->where('company_id', $user->company_id ?? -1);
        }

        $branchIds = $user->accessibleBranchIds();

        return $query->where('company_id', $user->company_id ?? -1)
            ->where(function (Builder $sub) use ($branchIds): void {
                $ids = $branchIds === [] ? [-1] : $branchIds;
                $sub->whereIn('origin_branch_id', $ids)
                    ->orWhereIn('destination_branch_id', $ids)
                    ->orWhereIn('current_branch_id', $ids);
            });
    }
}
