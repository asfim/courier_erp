<?php

namespace App\Modules\Fleet\Models;

use App\Modules\Accounting\Models\Expense;
use App\Modules\Organization\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleFuelLog extends Model
{
    protected $fillable = [
        'company_id',
        'branch_id',
        'vehicle_id',
        'fuel_date',
        'liters',
        'cost_per_liter',
        'total_cost',
        'odometer_km',
        'station_name',
        'receipt_reference',
        'expense_id',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'fuel_date' => 'date',
            'liters' => 'decimal:2',
            'cost_per_liter' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'odometer_km' => 'integer',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
