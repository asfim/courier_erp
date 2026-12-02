<?php

namespace App\Modules\Integration\Models;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantApiKey extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'merchant_id',
        'name',
        'api_key',
        'secret_hash',
        'secret_prefix',
        'abilities',
        'rate_limit_per_minute',
        'last_used_at',
        'is_active',
        'created_by',
    ];

    protected $hidden = ['secret_hash'];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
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
