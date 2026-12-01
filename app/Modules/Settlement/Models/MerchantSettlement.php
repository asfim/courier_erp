<?php

namespace App\Modules\Settlement\Models;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MerchantSettlement extends Model
{
    use Auditable;

    public const PAYMENT_METHODS = [
        'bank_transfer' => 'Bank Transfer',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'rocket' => 'Rocket',
        'cash' => 'Cash',
        'other' => 'Other',
    ];

    public const STATUSES = [
        'pending_approval' => 'Pending Approval',
        'approved' => 'Approved (Awaiting Payment)',
        'partially_paid' => 'Partially Paid',
        'completed' => 'Completed',
        'rejected' => 'Rejected',
        'reversed' => 'Reversed',
    ];

    protected $fillable = [
        'company_id',
        'merchant_id',
        'branch_id',
        'settlement_number',
        'cycle',
        'period_start',
        'period_end',
        'total_cod',
        'delivery_charges',
        'cod_charges',
        'other_charges',
        'adjustments',
        'net_payable',
        'paid_amount',
        'remaining_amount',
        'payment_method',
        'payment_reference',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'paid_by',
        'payment_date',
        'completed_at',
        'idempotency_key',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'total_cod' => 'decimal:2',
            'delivery_charges' => 'decimal:2',
            'cod_charges' => 'decimal:2',
            'other_charges' => 'decimal:2',
            'adjustments' => 'decimal:2',
            'net_payable' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'payment_date' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'settlements';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SettlementItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SettlementPayment::class)->orderBy('id');
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('Merchant')) {
            return $query->where('merchant_id', $user->merchant?->id ?? -1);
        }

        return $query->where('company_id', $user->company_id ?? -1);
    }
}
