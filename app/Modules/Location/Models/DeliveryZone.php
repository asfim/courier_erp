<?php

namespace App\Modules\Location\Models;

use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DeliveryZone extends Model
{
    use Auditable, SoftDeletes;

    public const TYPES = [
        'inside_city' => 'Inside City',
        'sub_urban' => 'Sub-Urban / Same District',
        'outside_city' => 'Outside City',
        'remote' => 'Remote Area',
    ];

    protected $fillable = [
        'company_id',
        'name',
        'code',
        'zone_type',
        'default_branch_id',
        'base_charge_1kg',
        'extra_kg_charge',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'base_charge_1kg' => 'decimal:2',
            'extra_kg_charge' => 'decimal:2',
        ];
    }

    public function auditModule(): string
    {
        return 'locations';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function defaultBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'default_branch_id');
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }
}
