<?php

namespace App\Modules\Fleet\Services;

use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleFuelLog;
use App\Modules\Fleet\Models\VehicleMaintenance;
use App\Modules\Fleet\Models\VehicleTrip;
use App\Modules\Identity\Services\AuditLogger;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FleetService
{
    public function __construct(
        private readonly AccountingService $accountingService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTrip(Vehicle $vehicle, User $actor, array $data): VehicleTrip
    {
        $prefix = 'TRP-'.now()->format('Ymd');
        $seq = (int) VehicleTrip::query()->where('trip_number', 'like', $prefix.'-%')->count() + 1;
        $tripNo = sprintf('%s-%06d', $prefix, $seq);
        while (VehicleTrip::query()->where('trip_number', $tripNo)->exists()) {
            $seq++;
            $tripNo = sprintf('%s-%06d', $prefix, $seq);
        }

        $startOdo = isset($data['start_odometer']) && $data['start_odometer'] !== ''
            ? (int) $data['start_odometer']
            : (int) $vehicle->current_odometer;

        return VehicleTrip::create([
            'company_id' => $vehicle->company_id,
            'vehicle_id' => $vehicle->id,
            'driver_employee_id' => $data['driver_employee_id'] ?? $vehicle->assigned_driver_id,
            'origin_branch_id' => $data['origin_branch_id'] ?? $vehicle->branch_id,
            'destination_branch_id' => $data['destination_branch_id'] ?? null,
            'trip_number' => $tripNo,
            'trip_date' => $data['trip_date'] ?? now()->toDateString(),
            'start_odometer' => $startOdo,
            'route_notes' => $data['route_notes'] ?? null,
            'status' => 'in_progress',
            'started_at' => now(),
            'created_by' => $actor->id,
        ]);
    }

    public function completeTrip(VehicleTrip $trip, User $actor, int $endOdometer, ?string $notes = null): VehicleTrip
    {
        return DB::transaction(function () use ($trip, $actor, $endOdometer, $notes): VehicleTrip {
            /** @var VehicleTrip $locked */
            $locked = VehicleTrip::query()->lockForUpdate()->findOrFail($trip->id);
            if ($locked->status === 'completed') {
                throw new \DomainException('Trip has already been completed.');
            }
            if ($endOdometer < $locked->start_odometer) {
                throw new \DomainException("End odometer ({$endOdometer}) cannot be less than start odometer ({$locked->start_odometer}).");
            }

            $distance = $endOdometer - $locked->start_odometer;
            $locked->update([
                'end_odometer' => $endOdometer,
                'distance_km' => $distance,
                'status' => 'completed',
                'completed_at' => now(),
                'route_notes' => $notes ?: $locked->route_notes,
            ]);

            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($locked->vehicle_id);
            if ($endOdometer > $vehicle->current_odometer) {
                $vehicle->update(['current_odometer' => $endOdometer]);
            }

            AuditLogger::log('trip_completed', 'fleet', $locked, null, ['distance_km' => $distance], "Completed trip {$locked->trip_number} ({$distance} km)", $actor->id);

            return $locked->fresh();
        });
    }

    /**
     * Log vehicle refueling and automatically post a balanced GL Fuel Expense when cost > 0.
     *
     * @param  array<string, mixed>  $data
     */
    public function logFuel(Vehicle $vehicle, User $actor, array $data): VehicleFuelLog
    {
        return DB::transaction(function () use ($vehicle, $actor, $data): VehicleFuelLog {
            $liters = Money::normalize($data['liters']);
            $cpl = Money::normalize($data['cost_per_liter']);
            $totalCost = Money::mul($liters, $cpl);

            if (Money::compare($totalCost, '0.00') <= 0) {
                throw new \DomainException('Fuel total cost must be positive.');
            }

            $odometer = (int) ($data['odometer_km'] ?? $vehicle->current_odometer);
            if ($odometer > $vehicle->current_odometer) {
                $vehicle->update(['current_odometer' => $odometer]);
            }

            $fuelLog = VehicleFuelLog::create([
                'company_id' => $vehicle->company_id,
                'branch_id' => $vehicle->branch_id,
                'vehicle_id' => $vehicle->id,
                'fuel_date' => $data['fuel_date'] ?? now()->toDateString(),
                'liters' => $liters,
                'cost_per_liter' => $cpl,
                'total_cost' => $totalCost,
                'odometer_km' => $odometer,
                'station_name' => $data['station_name'] ?? null,
                'receipt_reference' => $data['receipt_reference'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            if (Schema::hasTable('expenses') && Schema::hasTable('accounts')) {
                $accounts = $this->accountingService->ensureChartInitialized($vehicle->company_id);
                $expense = $this->accountingService->recordExpense([
                    'company_id' => $vehicle->company_id,
                    'branch_id' => $vehicle->branch_id,
                    'category' => 'fuel',
                    'expense_date' => $fuelLog->fuel_date->toDateString(),
                    'amount' => $totalCost,
                    'expense_account_id' => $accounts['5020']->id,
                    'payment_account_id' => $accounts['1020']->id,
                    'reference' => $data['receipt_reference'] ?? $vehicle->registration_number,
                    'description' => "Fuel {$liters}L for {$vehicle->registration_number}",
                    'idempotency_key' => "exp-fuel:{$fuelLog->id}",
                ], $actor);

                $fuelLog->update(['expense_id' => $expense->id]);
            }

            AuditLogger::log('vehicle_fuel_logged', 'fleet', $fuelLog, null, ['total_cost' => $totalCost], "Fuel logged for {$vehicle->registration_number}", $actor->id);

            return $fuelLog->fresh('expense');
        });
    }

    /**
     * Log maintenance or accident incident and record accounting maintenance expense if cost > 0.
     *
     * @param  array<string, mixed>  $data
     */
    public function logMaintenance(Vehicle $vehicle, User $actor, array $data): VehicleMaintenance
    {
        return DB::transaction(function () use ($vehicle, $actor, $data): VehicleMaintenance {
            $cost = Money::normalize($data['cost'] ?? '0.00');
            $status = $data['status'] ?? 'completed';

            $record = VehicleMaintenance::create([
                'company_id' => $vehicle->company_id,
                'branch_id' => $vehicle->branch_id,
                'vehicle_id' => $vehicle->id,
                'record_type' => $data['record_type'] ?? 'maintenance',
                'service_date' => $data['service_date'] ?? now()->toDateString(),
                'title' => $data['title'],
                'workshop_name' => $data['workshop_name'] ?? null,
                'cost' => $cost,
                'next_service_date' => $data['next_service_date'] ?? null,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            if ($status !== 'completed') {
                $vehicle->update(['status' => 'maintenance']);
            } elseif ($vehicle->status === 'maintenance') {
                $vehicle->update(['status' => 'active']);
            }

            if (Money::compare($cost, '0.00') > 0 && Schema::hasTable('expenses') && Schema::hasTable('accounts')) {
                $accounts = $this->accountingService->ensureChartInitialized($vehicle->company_id);
                $expense = $this->accountingService->recordExpense([
                    'company_id' => $vehicle->company_id,
                    'branch_id' => $vehicle->branch_id,
                    'category' => 'maintenance',
                    'expense_date' => $record->service_date->toDateString(),
                    'amount' => $cost,
                    'expense_account_id' => $accounts['5020']->id,
                    'payment_account_id' => $accounts['1020']->id,
                    'reference' => $vehicle->registration_number,
                    'description' => "{$record->record_type}: {$record->title} ({$vehicle->registration_number})",
                    'idempotency_key' => "exp-mnt:{$record->id}",
                ], $actor);

                $record->update(['expense_id' => $expense->id]);
            }

            AuditLogger::log('vehicle_maintenance_logged', 'fleet', $record, null, ['cost' => $cost, 'type' => $record->record_type], "Logged {$record->record_type} for {$vehicle->registration_number}", $actor->id);

            return $record->fresh('expense');
        });
    }
}
