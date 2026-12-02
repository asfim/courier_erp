<?php

namespace App\Modules\Fleet\Models;

use App\Modules\Accounting\Models\Expense;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleMaintenance extends Model
{
    protected $fillable = [
        'company_id',
        'branch_id',
        'vehicle_id',
        'record_type',
        'service_date',
        'title',
        'workshop_name',
        'cost',
        'next_service_date',
        'status',
        'expense_id',
        'notes',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'next_service_date' => 'date',
            'cost' => 'decimal:2',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
