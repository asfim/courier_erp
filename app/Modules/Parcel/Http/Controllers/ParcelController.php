<?php

namespace App\Modules\Parcel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Location\Models\Area;
use App\Modules\Location\Models\District;
use App\Modules\Location\Models\Division;
use App\Modules\Location\Models\Upazila;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Parcel\Http\Requests\StoreParcelRequest;
use App\Modules\Parcel\Http\Requests\UpdateParcelRequest;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\BarcodeService;
use App\Modules\Parcel\Services\ChargeEstimatorService;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParcelController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly ParcelBookingService $bookingService,
        private readonly ParcelStateMachine $stateMachine,
        private readonly ChargeEstimatorService $estimator,
        private readonly BarcodeService $barcodes,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Parcel::class);
        $user = $request->user();

        $parcels = Parcel::query()
            ->accessibleBy($user)
            ->with(['originBranch:id,name,code', 'destinationBranch:id,name,code', 'merchant:id,business_name,merchant_code', 'charge:parcel_id,total_charge'])
            ->when($request->filled('status'), fn ($q) => $q->where('current_status', $request->string('status')->toString()))
            ->when($request->filled('booking_type'), fn ($q) => $q->where('booking_type', $request->string('booking_type')->toString()))
            ->when($request->filled('payment_type'), fn ($q) => $q->where('payment_type', $request->string('payment_type')->toString()))
            ->when($request->filled('merchant_id') && ! $user->hasRole('Merchant'), fn ($q) => $q->where('merchant_id', (int) $request->input('merchant_id')))
            ->when($request->filled('from_date'), fn ($q) => $q->whereDate('created_at', '>=', $request->string('from_date')->toString()))
            ->when($request->filled('to_date'), fn ($q) => $q->whereDate('created_at', '<=', $request->string('to_date')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub
                    ->where('tracking_number', 'like', $term)
                    ->orWhere('invoice_number', 'like', $term)
                    ->orWhere('receiver_name', 'like', $term)
                    ->orWhere('receiver_phone', 'like', $term)
                    ->orWhere('sender_phone', 'like', $term));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('modules.parcel.index', [
            'parcels' => $parcels,
            'statuses' => ParcelStateMachine::STATUSES,
            'merchants' => $user->hasRole('Merchant')
                ? collect()
                : Merchant::query()->accessibleBy($user)->orderBy('business_name')->get(['id', 'business_name', 'merchant_code']),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Parcel::class);
        $user = $request->user();

        $duplicate = null;
        if ($request->filled('duplicate')) {
            $candidate = Parcel::query()->with('charge')->find((int) $request->input('duplicate'));
            if ($candidate && $user->can('view', $candidate)) {
                $duplicate = $candidate;
            }
        }

        return view('modules.parcel.create', array_merge(
            $this->bookingFormContext($request, $duplicate),
            [
                'duplicate' => $duplicate,
                'idempotencyKey' => (string) Str::uuid(),
            ],
        ));
    }

    public function store(StoreParcelRequest $request): RedirectResponse
    {
        $this->authorize('create', Parcel::class);
        $user = $request->user();
        $data = $request->validated();

        if ($user->hasRole('Merchant')) {
            $merchant = $user->merchant;
            if (! $merchant || $merchant->status !== 'active') {
                abort(403, 'Your merchant account must be active to book parcels.');
            }
            $data['company_id'] = $merchant->company_id;
            $data['merchant_id'] = $merchant->id;
            $data['origin_branch_id'] = $merchant->assigned_branch_id
                ?? Branch::query()->where('company_id', $merchant->company_id)->value('id');
            $this->stripManualChargeOverrides($data);
            $source = 'merchant_portal';
        } else {
            $companyId = (int) ($data['company_id'] ?: ($this->scopeService->activeCompanyId($user) ?? $user->company_id));
            $originBranchId = (int) ($data['origin_branch_id'] ?: $this->scopeService->activeBranchId($user));
            if (! $user->canAccessCompany($companyId) || ! $user->canAccessBranch($originBranchId)) {
                abort(403, 'Unauthorized company or origin branch.');
            }
            $data['company_id'] = $companyId;
            $data['origin_branch_id'] = $originBranchId;
            $source = 'web';
        }

        if ($request->hasFile('parcel_image')) {
            $data['image_path'] = $request->file('parcel_image')->store('parcels/images', 'public');
        }

        try {
            $parcel = $this->bookingService->book($data, $user, $source);
        } catch (\DomainException $e) {
            return back()->withErrors(['promo_code' => $e->getMessage()])->withInput();
        }

        return redirect()->route('parcels.show', $parcel)
            ->with('success', "Parcel booked successfully! Tracking #: {$parcel->tracking_number}");
    }

    public function bulkCreate(Request $request): View
    {
        $this->authorize('create', Parcel::class);
        $user = $request->user();
        $activeMerchant = $user->hasRole('Merchant') ? $user->merchant : null;

        return view('modules.parcel.bulk', [
            'companies' => $this->scopeService->accessibleCompanies($user),
            'originBranches' => $this->scopeService->accessibleBranches($user),
            'destinationBranches' => Branch::query()
                ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id))
                ->where('operating_status', 'active')
                ->orderBy('name')
                ->get(),
            'merchants' => $activeMerchant
                ? collect([$activeMerchant])
                : Merchant::query()->accessibleBy($user)->where('status', 'active')->orderBy('business_name')->get(),
            'activeMerchant' => $activeMerchant,
        ]);
    }

    public function bulkStore(Request $request): RedirectResponse
    {
        $this->authorize('create', Parcel::class);
        $user = $request->user();

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'origin_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'merchant_id' => ['nullable', 'integer', 'exists:merchants,id'],
            'rows' => ['required', 'array', 'min:1', 'max:50'],
            'rows.*.receiver_name' => ['required', 'string', 'max:150'],
            'rows.*.receiver_phone' => ['required', 'string', 'max:30'],
            'rows.*.receiver_address' => ['required', 'string', 'max:500'],
            'rows.*.destination_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'rows.*.invoice_number' => ['nullable', 'string', 'max:80'],
            'rows.*.product_description' => ['required', 'string', 'max:255'],
            'rows.*.weight_kg' => ['required', 'numeric', 'min:0.1', 'max:5000'],
            'rows.*.cod_amount' => ['nullable', 'numeric', 'min:0'],
            'rows.*.payment_type' => ['required', Rule::in(array_keys(Parcel::PAYMENT_TYPES))],
            'rows.*.booking_type' => ['required', Rule::in(array_keys(Parcel::BOOKING_TYPES))],
        ]);

        if ($user->hasRole('Merchant')) {
            $merchant = $user->merchant;
            if (! $merchant || $merchant->status !== 'active') {
                abort(403);
            }
            $companyId = $merchant->company_id;
            $originBranchId = $merchant->assigned_branch_id ?? Branch::query()->where('company_id', $companyId)->value('id');
            $merchantId = $merchant->id;
            $source = 'merchant_portal';
        } else {
            $companyId = (int) ($validated['company_id'] ?: $this->scopeService->activeCompanyId($user));
            $originBranchId = (int) ($validated['origin_branch_id'] ?: $this->scopeService->activeBranchId($user));
            if (! $user->canAccessCompany($companyId) || ! $user->canAccessBranch($originBranchId)) {
                abort(403);
            }
            $merchantId = $validated['merchant_id'] ?? null;
            $merchant = $merchantId ? Merchant::query()->find($merchantId) : null;
            $source = 'bulk_form';
        }

        $createdCount = DB::transaction(function () use ($validated, $user, $companyId, $originBranchId, $merchantId, $merchant, $source): int {
            $count = 0;
            foreach ($validated['rows'] as $row) {
                $this->bookingService->book([
                    'company_id' => $companyId,
                    'origin_branch_id' => $originBranchId,
                    'destination_branch_id' => $row['destination_branch_id'] ?? $originBranchId,
                    'merchant_id' => $merchantId,
                    'invoice_number' => $row['invoice_number'] ?? null,
                    'booking_type' => $row['booking_type'],
                    'payment_type' => $row['payment_type'],
                    'sender_name' => $merchant?->business_name ?? $user->name,
                    'sender_phone' => $merchant?->phone ?? ($user->phone ?? '01700000000'),
                    'sender_address' => $merchant?->address ?? 'Origin Branch',
                    'receiver_name' => $row['receiver_name'],
                    'receiver_phone' => $row['receiver_phone'],
                    'receiver_address' => $row['receiver_address'],
                    'product_description' => $row['product_description'],
                    'quantity' => 1,
                    'weight_kg' => $row['weight_kg'],
                    'cod_amount' => $row['cod_amount'] ?? 0,
                ], $user, $source);
                $count++;
            }

            return $count;
        });

        return redirect()->route('parcels.index')
            ->with('success', "{$createdCount} parcels created in bulk booking.");
    }

    public function show(Parcel $parcel): View
    {
        $this->authorize('view', $parcel);
        $parcel->load([
            'company',
            'originBranch',
            'destinationBranch',
            'currentBranch',
            'merchant',
            'customer',
            'booker',
            'charge',
            'items',
            'statusHistories.updater:id,name',
            'statusHistories.branch:id,name,code',
            'senderDistrict:id,name',
            'receiverDistrict:id,name',
            'receiverArea:id,name',
        ]);

        $allowedNextStatuses = $this->stateMachine->allowedNextStatuses($parcel->current_status);

        return view('modules.parcel.show', compact('parcel', 'allowedNextStatuses'));
    }

    public function edit(Request $request, Parcel $parcel): View
    {
        $this->authorize('update', $parcel);
        $parcel->load('charge');

        return view('modules.parcel.edit', array_merge(
            $this->bookingFormContext($request, $parcel),
            ['parcel' => $parcel],
        ));
    }

    public function update(UpdateParcelRequest $request, Parcel $parcel): RedirectResponse
    {
        $this->authorize('update', $parcel);
        $user = $request->user();
        $data = $request->validated();

        if ($user->hasRole('Merchant')) {
            $data['company_id'] = $parcel->company_id;
            $data['origin_branch_id'] = $parcel->origin_branch_id;
            $data['merchant_id'] = $parcel->merchant_id;
            $this->stripManualChargeOverrides($data);
        } else {
            $companyId = (int) ($data['company_id'] ?: $parcel->company_id);
            $originBranchId = (int) ($data['origin_branch_id'] ?: $parcel->origin_branch_id);
            if (! $user->canAccessCompany($companyId) || ! $user->canAccessBranch($originBranchId)) {
                abort(403, 'Unauthorized company or origin branch.');
            }
            $data['company_id'] = $companyId;
            $data['origin_branch_id'] = $originBranchId;
        }

        if ($request->hasFile('parcel_image')) {
            $data['image_path'] = $request->file('parcel_image')->store('parcels/images', 'public');
        }

        try {
            $this->bookingService->updateBooking($parcel, $data, $user);
        } catch (\DomainException $e) {
            return back()->withErrors(['booking' => $e->getMessage()])->withInput();
        }

        return redirect()->route('parcels.show', $parcel)->with('success', 'Parcel booking updated.');
    }

    public function cancel(Request $request, Parcel $parcel): RedirectResponse
    {
        $this->authorize('cancel', $parcel);
        $validated = $request->validate(['cancellation_reason' => ['required', 'string', 'max:255']]);

        try {
            $this->bookingService->cancel($parcel, $request->user(), $validated['cancellation_reason']);
        } catch (\DomainException $e) {
            return back()->withErrors(['cancel' => $e->getMessage()]);
        }

        return redirect()->route('parcels.show', $parcel)->with('success', "Parcel {$parcel->tracking_number} cancelled.");
    }

    public function approve(Request $request, Parcel $parcel): RedirectResponse
    {
        $this->authorize('approve', $parcel);
        $validated = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);

        $this->bookingService->setApproval($parcel, $request->user(), $validated['decision']);

        return back()->with('success', "Parcel booking {$validated['decision']}.");
    }

    public function transition(Request $request, Parcel $parcel): RedirectResponse
    {
        $this->authorize('transitionStatus', $parcel);

        $validated = $request->validate([
            'new_status' => ['required', 'string', Rule::in(ParcelStateMachine::STATUSES)],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'proof_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);

        if (! empty($validated['branch_id']) && ! $request->user()->canAccessBranch((int) $validated['branch_id'])) {
            abort(403, 'Unauthorized branch context.');
        }

        $proofPath = $request->hasFile('proof_image')
            ? $request->file('proof_image')->store('parcels/proofs', 'public')
            : null;

        try {
            $this->stateMachine->transition($parcel, $validated['new_status'], $request->user(), [
                'branch_id' => $validated['branch_id'] ?? $this->scopeService->activeBranchId($request->user()),
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'remarks' => $validated['remarks'] ?? null,
                'proof_image_path' => $proofPath,
            ]);
        } catch (\DomainException $e) {
            return back()->withErrors(['new_status' => $e->getMessage()]);
        }

        return redirect()->route('parcels.show', $parcel)->with('success', "Parcel status updated to {$validated['new_status']}.");
    }

    public function label(Request $request, Parcel $parcel): View
    {
        $this->authorize('print', $parcel);
        $parcel->load(['company', 'originBranch', 'destinationBranch', 'merchant', 'charge', 'receiverArea', 'receiverDistrict']);

        return view('modules.parcel.label', [
            'parcel' => $parcel,
            'format' => $request->string('format', 'thermal')->toString(),
            'barcodeSvg' => $this->barcodes->code128Svg($parcel->tracking_number, 1.7, 46),
            'qrSvg' => $this->barcodes->qrSvg($parcel->tracking_number, 3),
        ]);
    }

    public function bulkLabels(Request $request): View
    {
        $this->authorize('viewAny', Parcel::class);
        $user = $request->user();
        if (! $user->can('parcels.print')) {
            abort(403);
        }

        $ids = array_filter(array_map('intval', (array) $request->input('parcel_ids', [])));
        $parcels = Parcel::query()
            ->accessibleBy($user)
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->with(['company', 'originBranch', 'destinationBranch', 'receiverArea', 'receiverDistrict'])
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(function (Parcel $p) {
                $p->barcode_svg = $this->barcodes->code128Svg($p->tracking_number, 1.5, 40);
                $p->qr_svg = $this->barcodes->qrSvg($p->tracking_number, 3);

                return $p;
            });

        return view('modules.parcel.bulk-labels', [
            'parcels' => $parcels,
            'format' => $request->string('format', 'thermal')->toString(),
        ]);
    }

    public function invoice(Parcel $parcel): View
    {
        $this->authorize('print', $parcel);
        $parcel->load(['company', 'originBranch', 'destinationBranch', 'merchant', 'charge', 'items']);

        return view('modules.parcel.invoice', compact('parcel'));
    }

    public function estimateCharge(Request $request): JsonResponse
    {
        $user = $request->user();
        $merchant = null;

        if ($user->hasRole('Merchant')) {
            $merchant = $user->merchant;
        } elseif ($request->filled('merchant_id')) {
            $candidate = Merchant::query()->find((int) $request->input('merchant_id'));
            if ($candidate && $user->canAccessCompany($candidate->company_id)) {
                $merchant = $candidate;
            }
        }

        $input = $request->all();
        if (! empty($input['company_id']) && ! $user->canAccessCompany((int) $input['company_id'])) {
            unset($input['company_id']);
        }
        if (empty($input['company_id'])) {
            $input['company_id'] = $merchant?->company_id ?? $this->scopeService->activeCompanyId($user) ?? $user?->company_id;
        }

        $estimate = $this->estimator->calculate($input, $merchant);

        return response()->json($estimate);
    }

    public function downloadTemplate(): StreamedResponse
    {
        $this->authorize('create', Parcel::class);

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'invoice_number', 'receiver_name', 'receiver_phone', 'receiver_address',
                'product_description', 'quantity', 'weight_kg', 'cod_amount', 'product_value',
                'payment_type', 'booking_type', 'parcel_category', 'is_fragile', 'special_instructions',
            ]);
            fputcsv($out, [
                'INV-1001', 'Sample Receiver', '01711000000', 'House 12, Road 4, Dhanmondi, Dhaka',
                'Cotton T-Shirt', '1', '1.0', '850', '850', 'cod', 'regular', 'fashion', '0', 'Call before delivery',
            ]);
            fclose($out);
        }, 'parcel_bulk_import_template.csv');
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $this->authorize('create', Parcel::class);
        $user = $request->user();

        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'merchant_id' => ['nullable', 'integer', 'exists:merchants,id'],
            'origin_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        if ($user->hasRole('Merchant')) {
            $merchant = $user->merchant;
            $companyId = $merchant->company_id;
            $originBranchId = $merchant->assigned_branch_id ?? Branch::query()->where('company_id', $companyId)->value('id');
            $merchantId = $merchant->id;
        } else {
            $companyId = $this->scopeService->activeCompanyId($user) ?? $user->company_id;
            $originBranchId = (int) ($validated['origin_branch_id'] ?: $this->scopeService->activeBranchId($user));
            if (! $user->canAccessBranch($originBranchId)) {
                abort(403);
            }
            $merchantId = $validated['merchant_id'] ?? null;
        }

        $result = $this->bookingService->importFromCsv($request->file('csv_file'), $user, $companyId, $originBranchId, $merchantId);

        return redirect()->route('parcels.index')
            ->with('success', "CSV import completed: {$result['created']} parcels created, {$result['failed']} failed.")
            ->with('import_errors', $result['errors']);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Parcel::class);
        $user = $request->user();

        $parcels = Parcel::query()
            ->accessibleBy($user)
            ->with(['originBranch:id,name', 'destinationBranch:id,name', 'merchant:id,business_name', 'charge:parcel_id,total_charge'])
            ->latest('id')
            ->limit(2000)
            ->get();

        return response()->streamDownload(function () use ($parcels): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Tracking Number', 'Invoice', 'Status', 'Merchant', 'Origin Branch', 'Destination Branch',
                'Receiver Name', 'Receiver Phone', 'Weight (KG)', 'Payment Type', 'COD Amount', 'Total Charge', 'Created At',
            ]);
            foreach ($parcels as $p) {
                fputcsv($out, [
                    $p->tracking_number,
                    $p->invoice_number,
                    $p->current_status,
                    $p->merchant?->business_name ?? 'Direct Walk-In',
                    $p->originBranch?->name,
                    $p->destinationBranch?->name,
                    $p->receiver_name,
                    $p->receiver_phone,
                    $p->weight_kg,
                    $p->payment_type,
                    $p->cod_amount,
                    $p->charge?->total_charge ?? '0.00',
                    $p->created_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'parcels_export_'.now()->format('Ymd_His').'.csv');
    }

    /**
     * Build shared reference datasets for parcel create and edit forms.
     *
     * @return array<string, mixed>
     */
    private function bookingFormContext(Request $request, ?Parcel $sourceParcel = null): array
    {
        $user = $request->user();
        $activeMerchant = $user->hasRole('Merchant') ? $user->merchant : null;
        if ($user->hasRole('Merchant') && ! $activeMerchant) {
            abort(403, 'No merchant profile is linked to your account.');
        }

        $companies = $this->scopeService->accessibleCompanies($user);
        $selectedCompanyId = (int) ($request->old('company_id')
            ?? $sourceParcel?->company_id
            ?? $this->scopeService->activeCompanyId($user)
            ?? $user->company_id
            ?? $companies->first()?->id
            ?? 0);

        $receiverDivisionId = (int) ($request->old('receiver_division_id') ?? $sourceParcel?->receiver_division_id ?? 0);
        $receiverDistrictId = (int) ($request->old('receiver_district_id') ?? $sourceParcel?->receiver_district_id ?? 0);
        $receiverUpazilaId = (int) ($request->old('receiver_upazila_id') ?? $sourceParcel?->receiver_upazila_id ?? 0);

        return [
            'companies' => $companies,
            'selectedCompanyId' => $selectedCompanyId,
            'originBranches' => $this->scopeService->accessibleBranches($user),
            'destinationBranches' => Branch::query()
                ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id))
                ->where('operating_status', 'active')
                ->orderBy('name')
                ->get(),
            'merchants' => $activeMerchant
                ? collect([$activeMerchant])
                : Merchant::query()->accessibleBy($user)->where('status', 'active')->orderBy('business_name')->get(),
            'divisions' => Division::query()->where('status', 'active')->orderBy('name')->get(),
            'districts' => District::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'receiverDistricts' => $receiverDivisionId
                ? District::query()->where('division_id', $receiverDivisionId)->where('status', 'active')->orderBy('name')->get(['id', 'name'])
                : collect(),
            'receiverUpazilas' => $receiverDistrictId
                ? Upazila::query()->where('district_id', $receiverDistrictId)->where('status', 'active')->orderBy('name')->get(['id', 'name'])
                : collect(),
            'receiverAreas' => $receiverUpazilaId
                ? Area::query()->where('upazila_id', $receiverUpazilaId)->where('status', 'active')->orderBy('name')->get(['id', 'name'])
                : collect(),
            'activeMerchant' => $activeMerchant,
        ];
    }

    /**
     * Prevent merchant portal bookings from supplying manual charge overrides.
     *
     * @param  array<string, mixed>  $data
     */
    private function stripManualChargeOverrides(array &$data): void
    {
        unset(
            $data['pricing_zone'],
            $data['delivery_charge'],
            $data['extra_weight_charge'],
            $data['cod_charge'],
            $data['fragile_charge'],
            $data['express_charge'],
            $data['packaging_charge'],
            $data['insurance_charge'],
            $data['remote_charge'],
            $data['surcharges_total'],
            $data['discount_amount'],
            $data['total_charge'],
            $data['merchant_net_payable'],
            $data['charge_form_mode'],
            $data['manual_charge_fields'],
        );
    }
}
