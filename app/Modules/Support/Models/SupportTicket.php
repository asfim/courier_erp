<?php

namespace App\Modules\Support\Models;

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

class SupportTicket extends Model
{
    use Auditable;

    public const CATEGORIES = [
        'parcel_delay' => 'Parcel Delivery Delay',
        'lost_parcel' => 'Missing / Lost Parcel',
        'damaged_parcel' => 'Damaged Item',
        'cod_settlement' => 'COD / Settlement Inquiry',
        'pickup_issue' => 'Pickup Issue',
        'general' => 'General Inquiry',
    ];

    public const PRIORITIES = [
        'low' => 'Low (48h SLA)',
        'medium' => 'Medium (24h SLA)',
        'high' => 'High (12h SLA)',
        'urgent' => 'Urgent (4h SLA)',
    ];

    public const STATUSES = [
        'open' => 'Open',
        'in_progress' => 'In Progress',
        'waiting_customer' => 'Waiting Customer / Merchant',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'merchant_id',
        'customer_id',
        'parcel_id',
        'created_by',
        'assigned_to',
        'ticket_number',
        'category',
        'priority',
        'subject',
        'description',
        'status',
        'sla_due_at',
        'first_responded_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'sla_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'support';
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(SupportTicketReply::class)->orderBy('id');
    }

    public function isSlaBreached(): bool
    {
        if (! $this->sla_due_at || in_array($this->status, ['resolved', 'closed'], true)) {
            return false;
        }

        return now()->gt($this->sla_due_at);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('Merchant')) {
            $mId = $user->merchant?->id;

            return $query->where(function ($sub) use ($user, $mId): void {
                $sub->where('created_by', $user->id);
                if ($mId) {
                    $sub->orWhere('merchant_id', $mId);
                }
            });
        }

        if ($user->hasRole('Customer')) {
            $cId = $user->customer?->id;

            return $query->where(function ($sub) use ($user, $cId): void {
                $sub->where('created_by', $user->id);
                if ($cId) {
                    $sub->orWhere('customer_id', $cId);
                }
            });
        }

        return $query->where('company_id', $user->company_id ?? -1);
    }
}
