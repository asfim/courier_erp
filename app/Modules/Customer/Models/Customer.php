<?php

namespace App\Modules\Customer\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'branch_id',
        'user_id',
        'customer_code',
        'name',
        'phone',
        'alternative_phone',
        'email',
        'status',
        'notes',
    ];

    public function auditModule(): string
    {
        return 'customers';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function parcels(): HasMany
    {
        return $this->hasMany(Parcel::class);
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(CustomerFeedback::class)->latest('id');
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasRole('Customer')) {
            return $query->where('user_id', $user->id);
        }

        if ($user->hasCompanyWideScope()) {
            return $query->where('company_id', $user->company_id ?? -1);
        }

        $branchIds = $user->accessibleBranchIds();

        return $query->where('company_id', $user->company_id ?? -1)
            ->where(fn ($sub) => $sub->whereNull('branch_id')->orWhereIn('branch_id', $branchIds === [] ? [-1] : $branchIds));
    }
}
