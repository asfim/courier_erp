<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleTrip;
use App\Modules\Fleet\Services\FleetService;
use App\Modules\HR\Models\Employee;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FleetController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly FleetService $fleetService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Vehicle::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $vehicles = Vehicle::query()
            ->accessibleBy($user)
            ->where('company_id', $companyId)
            ->with(['branch:id,name', 'assignedDriver:id,full_name,employee_code'])
            ->orderBy('registration_number')
            ->get();

        $activeTrips = VehicleTrip::query()
            ->where('company_id', $companyId)
            ->where('status', 'in_progress')
            ->with(['vehicle:id,registration_number', 'driver:id,full_name', 'originBranch:id,name', 'destinationBranch:id,name'])
            ->latest('id')
            ->get();

        $expiringCount = $vehicles->filter(fn (Vehicle $v) => $v->isDocumentExpiringSoon(30))->count();
        $branches = Branch::query()->where('company_id', $companyId)->orderBy('name')->get();
        $drivers = Employee::query()->where('company_id', $companyId)->where('status', 'active')->orderBy('full_name')->get(['id', 'full_name', 'employee_code']);

        return view('modules.fleet.index', compact('vehicles', 'activeTrips', 'expiringCount', 'branches', 'drivers', 'companyId'));
    }

    public function storeVehicle(Request $request): RedirectResponse
    {
        $this->authorize('create', Vehicle::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'assigned_driver_id' => ['nullable', 'integer', 'exists:employees,id'],
            'registration_number' => ['required', 'string', 'max:40', Rule::unique('vehicles', 'registration_number')->where('company_id', $companyId)],
            'vehicle_type' => ['required', Rule::in(array_keys(Vehicle::TYPES))],
            'brand_model' => ['nullable', 'string', 'max:120'],
            'capacity_kg' => ['nullable', 'numeric', 'min:0'],
            'current_odometer' => ['nullable', 'integer', 'min:0'],
            'insurance_expiry_date' => ['nullable', 'date'],
            'fitness_expiry_date' => ['nullable', 'date'],
            'route_permit_expiry_date' => ['nullable', 'date'],
        ]);

        $vehicle = Vehicle::create(array_merge($validated, [
            'company_id' => $companyId,
            'registration_number' => strtoupper(trim($validated['registration_number'])),
            'capacity_kg' => $validated['capacity_kg'] ?? '0.00',
            'current_odometer' => $validated['current_odometer'] ?? 0,
            'status' => 'active',
        ]));

        return redirect()->route('fleet.show', $vehicle)->with('status', "Registered vehicle {$vehicle->registration_number}.");
    }

    public function show(Vehicle $vehicle): View
    {
        $this->authorize('view', $vehicle);
        $vehicle->load(['company', 'branch', 'assignedDriver', 'trips.originBranch', 'trips.destinationBranch', 'trips.driver', 'fuelLogs.expense', 'maintenances.expense']);

        $branches = Branch::query()->where('company_id', $vehicle->company_id)->where('operating_status', 'active')->orderBy('name')->get();
        $drivers = Employee::query()->where('company_id', $vehicle->company_id)->where('status', 'active')->orderBy('full_name')->get(['id', 'full_name', 'employee_code']);

        return view('modules.fleet.show', compact('vehicle', 'branches', 'drivers'));
    }

    public function startTrip(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('update', $vehicle);
        $validated = $request->validate([
            'driver_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'origin_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'destination_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'trip_date' => ['required', 'date'],
            'start_odometer' => ['nullable', 'integer', 'min:0'],
            'route_notes' => ['nullable', 'string', 'max:300'],
        ]);

        $trip = $this->fleetService->createTrip($vehicle, $request->user(), $validated);

        return back()->with('status', "Started trip {$trip->trip_number}.");
    }

    public function completeTrip(Request $request, VehicleTrip $trip): RedirectResponse
    {
        $vehicle = Vehicle::query()->findOrFail($trip->vehicle_id);
        $this->authorize('update', $vehicle);

        $validated = $request->validate([
            'end_odometer' => ['required', 'integer', 'min:0'],
            'route_notes' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            $completed = $this->fleetService->completeTrip($trip, $request->user(), (int) $validated['end_odometer'], $validated['route_notes'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['fleet' => $e->getMessage()]);
        }

        return back()->with('status', "Completed trip {$completed->trip_number} ({$completed->distance_km} km).");
    }

    public function storeFuel(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('update', $vehicle);
        $validated = $request->validate([
            'fuel_date' => ['required', 'date'],
            'liters' => ['required', 'numeric', 'min:0.1'],
            'cost_per_liter' => ['required', 'numeric', 'min:0.01'],
            'odometer_km' => ['nullable', 'integer', 'min:0'],
            'station_name' => ['nullable', 'string', 'max:140'],
            'receipt_reference' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $log = $this->fleetService->logFuel($vehicle, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['fleet' => $e->getMessage()]);
        }

        return back()->with('status', "Logged fuel ({$log->total_cost}) and created accounting expense.");
    }

    public function storeMaintenance(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('update', $vehicle);
        $validated = $request->validate([
            'record_type' => ['required', 'in:maintenance,accident'],
            'service_date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:180'],
            'workshop_name' => ['nullable', 'string', 'max:140'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'next_service_date' => ['nullable', 'date'],
            'status' => ['required', 'in:scheduled,in_progress,completed'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $record = $this->fleetService->logMaintenance($vehicle, $request->user(), $validated);

        return back()->with('status', "Recorded {$record->record_type}: {$record->title}.");
    }

    private function resolveCompanyId(User $user, Request $request): int
    {
        if (! $user->isSuperAdmin()) {
            return (int) ($user->company_id ?? -1);
        }

        return (int) ($request->integer('company_id')
            ?: $this->scopeService->activeCompanyId($user)
            ?: Company::query()->value('id'));
    }
}
