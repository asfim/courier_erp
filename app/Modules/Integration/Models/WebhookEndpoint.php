<?php

namespace App\Modules\Integration\Models;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    use Auditable;

    public const EVENTS = [
        'parcel.booked' => 'Parcel Booked',
        'parcel.status_changed' => 'Parcel Status Changed',
        'parcel.delivered' => 'Parcel Delivered',
        'settlement.completed' => 'Settlement Paid',
    ];

    protected $fillable = [
        'company_id',
        'merchant_id',
        'name',
        'url',
        'signing_secret',
        'subscribed_events',
        'is_active',
        'created_by',
    ];

    protected $hidden = ['signing_secret'];

    protected function casts(): array
    {
        return [
            'subscribed_events' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function auditModule(): string
    {
        return 'api_webhooks';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class)->latest('id');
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
