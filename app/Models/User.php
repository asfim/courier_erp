<?php

namespace App\Models;

use App\Modules\Customer\Models\Customer;
use App\Modules\Identity\Models\AuditLog;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\UserInvitation;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\Department;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $guard_name = 'web';

    protected $fillable = [
        'company_id',
        'primary_branch_id',
        'department_id',
        'name',
        'user_type',
        'email',
        'phone',
        'employee_code',
        'password',
        'avatar_path',
        'status',
        'two_factor_enabled',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'failed_login_attempts',
        'locked_until',
        'last_login_at',
        'last_login_ip',
        'force_password_change',
        'invited_by',
        'invitation_accepted_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_enabled' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'force_password_change' => 'boolean',
            'invitation_accepted_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'users';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function primaryBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'primary_branch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_users')
            ->withPivot(['is_primary', 'can_access_financials', 'assigned_by'])
            ->withTimestamps();
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function merchant(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Merchant::class, 'user_id');
    }

    public function customer(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Customer::class, 'user_id');
    }

    public function employee(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\HR\Models\Employee::class, 'user_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Admin');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked'
            || ($this->locked_until !== null && $this->locked_until->isFuture());
    }

    public function hasCompanyWideScope(): bool
    {
        return $this->hasAnyRole([
            'Super Admin',
            'Company Admin',
            'Operations Manager',
            'Accounts Manager',
            'HR Manager',
            'Support Agent',
        ]);
    }

    public function primaryRoleName(): string
    {
        return $this->getRoleNames()->first() ?? ucfirst($this->user_type ?? 'User');
    }

    /**
     * Resolve all branch IDs this user is authorized to access.
     *
     * @return list<int>
     */
    public function accessibleBranchIds(): array
    {
        if ($this->isSuperAdmin()) {
            return Branch::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        if ($this->hasCompanyWideScope() && $this->company_id) {
            return Branch::query()
                ->where('company_id', $this->company_id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $branchIds = $this->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
        if ($this->primary_branch_id) {
            $branchIds[] = (int) $this->primary_branch_id;
        }

        return array_values(array_unique($branchIds));
    }

    public function canAccessCompany(?int $companyId): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $companyId !== null && (int) $this->company_id === (int) $companyId;
    }

    public function canAccessBranch(?int $branchId): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($branchId === null) {
            return false;
        }

        return in_array((int) $branchId, $this->accessibleBranchIds(), true);
    }

    public function canViewFinancialData(?int $branchId = null): bool
    {
        if ($this->isSuperAdmin() || $this->hasAnyRole(['Company Admin', 'Accounts Manager'])) {
            return true;
        }

        if (! $this->can('financials.view')) {
            return false;
        }

        if ($branchId === null) {
            return true;
        }

        $pivot = $this->branches()->where('branches.id', $branchId)->first()?->pivot;

        return (bool) ($pivot?->can_access_financials ?? $this->hasAnyRole(['Branch Manager', 'Franchise Owner']));
    }
}
