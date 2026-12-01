<?php

namespace App\Modules\Hub\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Hub extends Model
{
    use Auditable, SoftDeletes;

    public const TYPES = [
        'main' => 'Main Hub',
        'regional' => 'Regional Hub',
        'sorting' => 'Sorting Hub',
        'destination' => 'Destination Hub',
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'manager_id',
        'name',
        'code',
        'hub_type',
        'phone',
        'email',
        'address',
        'division',
        'district',
        'latitude',
        'longitude',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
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

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'hub_staff')
            ->withPivot(['role_title', 'assigned_by'])
            ->withTimestamps();
    }

    public function currentParcels(): HasMany
    {
        return $this->hasMany(Parcel::class, 'current_hub_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(HubReceipt::class);
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(HubDispatch::class);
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

        return $query->where('company_id', $user->company_id ?? -1)
            ->where(function (Builder $sub) use ($user, $branchIds): void {
                $sub->where('manager_id', $user->id)
                    ->orWhereHas('staff', fn ($s) => $s->where('users.id', $user->id))
                    ->orWhereIn('branch_id', $branchIds === [] ? [-1] : $branchIds);
            });
    }
}
