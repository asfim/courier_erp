<?php

namespace App\Modules\Parcel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hub\Models\Hub;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Parcel\Models\ParcelScan;
use App\Modules\Parcel\Services\ScanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScanController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly ScanService $scanService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if (! $user->can('parcels.receive') && ! $user->can('hubs.receive') && ! $user->can('hubs.dispatch')) {
            abort(403);
        }

        $recentScans = ParcelScan::query()
            ->with(['parcel:id,tracking_number,current_status', 'branch:id,name', 'hub:id,name', 'scanner:id,name'])
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->latest('scanned_at')
            ->limit(25)
            ->get();

        return view('modules.parcel.scan', [
            'branches' => $this->scopeService->accessibleBranches($user),
            'hubs' => Hub::query()->accessibleBy($user)->where('status', 'active')->orderBy('name')->get(),
            'scanActions' => ScanService::SCAN_TARGET_STATUS,
            'recentScans' => $recentScans,
        ]);
    }

    public function scan(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('parcels.receive') && ! $user->can('hubs.receive') && ! $user->can('hubs.dispatch')) {
            abort(403);
        }

        $validated = $request->validate([
            'barcode_value' => ['required', 'string', 'max:64'],
            'scan_type' => ['required', 'string', Rule::in(array_keys(ScanService::SCAN_TARGET_STATUS))],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'hub_id' => ['nullable', 'integer', 'exists:hubs,id'],
            'scan_method' => ['nullable', Rule::in(['usb_scanner', 'camera', 'manual'])],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $scan = $this->scanService->scanParcel(
                $validated['barcode_value'],
                $validated['scan_type'],
                $user,
                $validated,
            );
        } catch (\DomainException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['barcode_value' => $e->getMessage()])->withInput();
        }

        $scan->load('parcel:id,tracking_number,current_status');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Scan recorded: {$scan->parcel->tracking_number} -> {$scan->parcel->current_status}",
                'scan' => $scan,
            ]);
        }

        return back()->with('success', "Scan recorded: {$scan->parcel->tracking_number} moved to {$scan->parcel->current_status}.");
    }
}
