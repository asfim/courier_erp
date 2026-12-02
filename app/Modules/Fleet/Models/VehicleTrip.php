<?php

namespace App\Modules\Fleet\Models;

use App\Modules\HR\Models\Employee;
use App\Modules\Organization\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleTrip extends Model
{
    protected $fillable = [
        'company_id',
        'vehicle_id',
        'driver_employee_id',
        'origin_branch_id',
        'destination_branch_id',
        'trip_number',
        'trip_date',
        'start_odometer',
        'end_odometer',
        'distance_km',
        'route_notes',
        'status',
        'started_at',
        'completed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'trip_date' => 'date',
            'start_odometer' => 'integer',
            'end_odometer' => 'integer',
            'distance_km' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'driver_employee_id');
    }

    public function originBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'origin_branch_id');
    }

    public function destinationBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'destination_branch_id');
    }
}
