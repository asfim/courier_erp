<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    public const TYPES = [
        'main' => 'Main Branch',
        'regional' => 'Regional Branch',
        'delivery' => 'Delivery Branch',
        'pickup' => 'Pickup Branch',
        'franchise' => 'Franchise Branch',
    ];

    public const OPERATING_STATUSES = [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'temporarily_closed' => 'Temporarily Closed',
    ];

    protected $fillable = [
        'company_id',
        'name',
        'code',
        'branch_type',
        'manager_id',
        'phone',
        'alternative_phone',
        'email',
        'address',
        'division',
        'district',
        'upazila',
        'area',
        'latitude',
        'longitude',
        'opening_date',
        'operating_status',
        'is_head_office',
    ];

    protected function casts(): array
    {
        return [
            'opening_date' => 'date',
            'is_head_office' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function auditModule(): string
    {
        return 'branches';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_users')
            ->withPivot(['is_primary', 'can_access_financials', 'assigned_by'])
            ->withTimestamps();
    }

    public function primaryUsers(): HasMany
    {
        return $this->hasMany(User::class, 'primary_branch_id');
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasCompanyWideScope()) {
            return $query->where('company_id', $user->company_id);
        }

        $branchIds = $user->accessibleBranchIds();

        return $query->whereIn('id', $branchIds === [] ? [-1] : $branchIds);
    }
}
