<?php

namespace App\Modules\Fleet\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    use Auditable;

    public const TYPES = [
        'motorcycle' => 'Motorcycle',
        'van' => 'Delivery Van',
        'pickup_truck' => 'Pickup Truck',
        'covered_van' => 'Covered Cargo Van',
        'truck' => 'Heavy Truck',
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'assigned_driver_id',
        'registration_number',
        'vehicle_type',
        'brand_model',
        'capacity_kg',
        'current_odometer',
        'insurance_expiry_date',
        'fitness_expiry_date',
        'route_permit_expiry_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'capacity_kg' => 'decimal:2',
            'current_odometer' => 'integer',
            'insurance_expiry_date' => 'date',
            'fitness_expiry_date' => 'date',
            'route_permit_expiry_date' => 'date',
        ];
    }

    public function auditModule(): string
    {
        return 'fleet';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assignedDriver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_driver_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(VehicleTrip::class)->latest('id');
    }

    public function fuelLogs(): HasMany
    {
        return $this->hasMany(VehicleFuelLog::class)->latest('id');
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(VehicleMaintenance::class)->latest('id');
    }

    public function isDocumentExpiringSoon(int $days = 30): bool
    {
        $cutoff = now()->addDays($days);
        foreach ([$this->insurance_expiry_date, $this->fitness_expiry_date, $this->route_permit_expiry_date] as $dt) {
            if ($dt && $dt->lte($cutoff)) {
                return true;
            }
        }

        return false;
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where('company_id', $user->company_id ?? -1);
    }
}
