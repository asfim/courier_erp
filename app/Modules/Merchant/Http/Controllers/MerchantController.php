<?php

namespace App\Modules\Merchant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Location\Models\Division;
use App\Modules\Merchant\Http\Requests\StoreMerchantRequest;
use App\Modules\Merchant\Http\Requests\UpdateMerchantRequest;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Merchant\Models\MerchantAddress;
use App\Modules\Organization\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class MerchantController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Merchant::class);
        $user = $request->user();

        $merchants = Merchant::query()
            ->accessibleBy($user)
            ->with(['company:id,name,code', 'assignedBranch:id,name,code', 'district:id,name'])
            ->withCount('parcels')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('branch_id') && $user->canAccessBranch((int) $request->input('branch_id')), fn ($q) => $q->where('assigned_branch_id', (int) $request->input('branch_id')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('business_name', 'like', $term)->orWhere('merchant_code', 'like', $term)->orWhere('owner_name', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('modules.merchant.index', [
            'merchants' => $merchants,
            'branches' => $this->scopeService->accessibleBranches($user),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Merchant::class);
        $user = $request->user();

        return view('modules.merchant.create', [
            'companies' => $this->scopeService->accessibleCompanies($user),
            'branches' => $this->scopeService->accessibleBranches($user),
            'divisions' => Division::query()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreMerchantRequest $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Merchant::class);
        $actor = $request->user();
        $data = $request->validated();

        $companyId = $actor->isSuperAdmin() ? (int) $data['company_id'] : (int) $actor->company_id;
        if (! $actor->canAccessCompany($companyId)) {
            abort(403);
        }

        if (! empty($data['assigned_branch_id'])) {
            if (! $actor->canAccessBranch((int) $data['assigned_branch_id'])) {
                abort(403, 'Unauthorized branch assignment.');
            }
            $assignedBranch = Branch::query()->find((int) $data['assigned_branch_id']);
            if (! $assignedBranch || (int) $assignedBranch->company_id !== $companyId) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Selected branch does not belong to the selected company.',
                        'errors' => ['assigned_branch_id' => ['Selected branch does not belong to the selected company.']],
                    ], 422);
                }

                return back()->withErrors(['assigned_branch_id' => 'Selected branch does not belong to the selected company.'])->withInput();
            }
        }

        $defaultBranchId = Branch::query()
            ->where('company_id', $companyId)
            ->where('operating_status', 'active')
            ->value('id');
        $assignedBranchId = ! empty($data['assigned_branch_id'])
            ? (int) $data['assigned_branch_id']
            : (((int) ($actor->primaryBranch?->company_id ?? 0) === $companyId) ? $actor->primary_branch_id : $defaultBranchId);

        if ($request->hasFile('nid_document')) {
            $data['nid_document_path'] = $request->file('nid_document')->store('merchants/docs', 'public');
        }
        if ($request->hasFile('trade_license')) {
            $data['trade_license_path'] = $request->file('trade_license')->store('merchants/docs', 'public');
        }

        $merchant = DB::transaction(function () use ($data, $companyId, $assignedBranchId, $actor, $request): Merchant {
            $portalUserId = null;
            if ($request->boolean('create_portal_user') && ! empty($data['email'])) {
                $existingUser = User::query()->where('email', strtolower($data['email']))->first();
                if ($existingUser) {
                    $portalUserId = $existingUser->id;
                    $existingUser->assignRole('Merchant');
                } else {
                    $portalUser = User::create([
                        'company_id' => $companyId,
                        'primary_branch_id' => $assignedBranchId,
                        'name' => $data['owner_name'],
                        'user_type' => 'merchant',
                        'email' => strtolower($data['email']),
                        'phone' => $data['phone'],
                        'password' => Hash::make($data['portal_password']),
                        'email_verified_at' => now(),
                        'status' => 'active',
                    ]);
                    $portalUser->assignRole('Merchant');
                    $portalUserId = $portalUser->id;
                }
            }

            $seq = (int) Merchant::withTrashed()->where('company_id', $companyId)->count() + 1;
            $code = sprintf('MRC-%05d', $seq);
            while (Merchant::withTrashed()->where('merchant_code', $code)->exists()) {
                $seq++;
                $code = sprintf('MRC-%05d', $seq);
            }

            $autoApprove = $actor->can('merchants.approve');

            $merchant = Merchant::create([
                'company_id' => $companyId,
                'assigned_branch_id' => $assignedBranchId,
                'user_id' => $portalUserId,
                'merchant_code' => $code,
                'business_name' => $data['business_name'],
                'owner_name' => $data['owner_name'],
                'business_type' => $data['business_type'],
                'phone' => $data['phone'],
                'alternative_phone' => $data['alternative_phone'] ?? null,
                'email' => $data['email'] ?? null,
                'address' => $data['address'],
                'division_id' => $data['division_id'] ?? null,
                'district_id' => $data['district_id'] ?? null,
                'upazila_id' => $data['upazila_id'] ?? null,
                'area_id' => $data['area_id'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'bank_branch' => $data['bank_branch'] ?? null,
                'bank_account_name' => $data['bank_account_name'] ?? null,
                'bank_account_number' => $data['bank_account_number'] ?? null,
                'routing_number' => $data['routing_number'] ?? null,
                'mobile_banking_provider' => $data['mobile_banking_provider'],
                'mobile_banking_number' => $data['mobile_banking_number'] ?? null,
                'settlement_cycle' => $data['settlement_cycle'],
                'cod_charge_percent' => $data['cod_charge_percent'],
                'return_charge_percent' => $data['return_charge_percent'],
                'default_inside_city_charge' => $data['default_inside_city_charge'] ?? null,
                'nid_number' => $data['nid_number'] ?? null,
                'trade_license_number' => $data['trade_license_number'] ?? null,
                'nid_document_path' => $data['nid_document_path'] ?? null,
                'trade_license_path' => $data['trade_license_path'] ?? null,
                'status' => $autoApprove ? 'active' : 'pending',
                'approved_by' => $autoApprove ? $actor->id : null,
                'approved_at' => $autoApprove ? now() : null,
            ]);

            MerchantAddress::create([
                'merchant_id' => $merchant->id,
                'label' => 'Primary Pickup Hub',
                'contact_name' => $data['owner_name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'division_id' => $data['division_id'] ?? null,
                'district_id' => $data['district_id'] ?? null,
                'upazila_id' => $data['upazila_id'] ?? null,
                'area_id' => $data['area_id'] ?? null,
                'is_default' => true,
            ]);

            return $merchant;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Merchant {$merchant->business_name} ({$merchant->merchant_code}) registered successfully.",
                'merchant' => [
                    'id' => $merchant->id,
                    'company_id' => $merchant->company_id,
                    'assigned_branch_id' => $merchant->assigned_branch_id,
                    'merchant_code' => $merchant->merchant_code,
                    'business_name' => $merchant->business_name,
                    'phone' => $merchant->phone,
                    'address' => $merchant->address,
                    'district_id' => $merchant->district_id,
                    'status' => $merchant->status,
                ],
            ], 201);
        }

        return $this->safeRedirect($request, route('merchants.show', $merchant))
            ->with('success', "Merchant {$merchant->business_name} ({$merchant->merchant_code}) registered successfully.");
    }

    public function show(Request $request, Merchant $merchant): View|JsonResponse
    {
        $this->authorize('view', $merchant);

        if ($request->expectsJson()) {
            return response()->json([
                'merchant' => [
                    'id' => $merchant->id,
                    'company_id' => $merchant->company_id,
                    'assigned_branch_id' => $merchant->assigned_branch_id,
                    'merchant_code' => $merchant->merchant_code,
                    'business_name' => $merchant->business_name,
                    'owner_name' => $merchant->owner_name,
                    'business_type' => $merchant->business_type,
                    'phone' => $merchant->phone,
                    'alternative_phone' => $merchant->alternative_phone,
                    'email' => $merchant->email,
                    'district_id' => $merchant->district_id,
                    'address' => $merchant->address,
                    'settlement_cycle' => $merchant->settlement_cycle,
                    'cod_charge_percent' => (string) $merchant->cod_charge_percent,
                    'return_charge_percent' => (string) $merchant->return_charge_percent,
                    'default_inside_city_charge' => $merchant->default_inside_city_charge !== null ? (string) $merchant->default_inside_city_charge : null,
                    'mobile_banking_provider' => $merchant->mobile_banking_provider,
                    'mobile_banking_number' => $merchant->mobile_banking_number,
                    'status' => $merchant->status,
                ],
            ]);
        }

        $merchant->load(['company', 'assignedBranch', 'user', 'division', 'district', 'upazila', 'area', 'addresses.district']);

        $parcels = $merchant->parcels()->with('charge')->latest('id')->paginate(10);
        $stats = [
            'total' => $merchant->parcels()->count(),
            'delivered' => $merchant->parcels()->where('current_status', 'Delivered')->count(),
            'returned' => $merchant->parcels()->where('current_status', 'Returned to Merchant')->count(),
            'cod_volume' => (string) ($merchant->parcels()->sum('cod_amount') ?? '0.00'),
        ];

        return view('modules.merchant.show', compact('merchant', 'parcels', 'stats'));
    }

    public function edit(Request $request, Merchant $merchant): View
    {
        $this->authorize('update', $merchant);
        $user = $request->user();

        return view('modules.merchant.edit', [
            'merchant' => $merchant,
            'branches' => $this->scopeService->accessibleBranches($user, $merchant->company_id),
            'divisions' => Division::query()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateMerchantRequest $request, Merchant $merchant): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $merchant);
        $actor = $request->user();
        $data = $request->validated();

        if ($actor->hasRole('Merchant')) {
            unset($data['assigned_branch_id'], $data['cod_charge_percent'], $data['return_charge_percent'], $data['default_inside_city_charge'], $data['status']);
        } elseif (! empty($data['assigned_branch_id'])) {
            if (! $actor->canAccessBranch((int) $data['assigned_branch_id'])) {
                abort(403, 'Unauthorized branch assignment.');
            }
            $assignedBranch = Branch::query()->find((int) $data['assigned_branch_id']);
            if (! $assignedBranch || (int) $assignedBranch->company_id !== (int) $merchant->company_id) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Selected branch does not belong to this merchant company.',
                        'errors' => ['assigned_branch_id' => ['Selected branch does not belong to this merchant company.']],
                    ], 422);
                }

                return back()->withErrors(['assigned_branch_id' => 'Selected branch does not belong to this merchant company.'])->withInput();
            }
        }

        if (empty($data['status'])) {
            unset($data['status']);
        }

        if ($request->hasFile('nid_document')) {
            $data['nid_document_path'] = $request->file('nid_document')->store('merchants/docs', 'public');
        }
        if ($request->hasFile('trade_license')) {
            $data['trade_license_path'] = $request->file('trade_license')->store('merchants/docs', 'public');
        }

        $merchant->update($data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Merchant {$merchant->business_name} updated successfully.",
                'merchant' => [
                    'id' => $merchant->id,
                    'company_id' => $merchant->company_id,
                    'assigned_branch_id' => $merchant->assigned_branch_id,
                    'merchant_code' => $merchant->merchant_code,
                    'business_name' => $merchant->business_name,
                    'phone' => $merchant->phone,
                    'address' => $merchant->address,
                    'district_id' => $merchant->district_id,
                    'status' => $merchant->status,
                ],
            ]);
        }

        return $this->safeRedirect($request, route('merchants.show', $merchant))->with('success', 'Merchant profile updated.');
    }

    public function approve(Request $request, Merchant $merchant): RedirectResponse
    {
        $this->authorize('approve', $merchant);
        $merchant->update([
            'status' => 'active',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        AuditLogger::log('merchant_approved', 'merchants', $merchant, null, ['status' => 'active'], "Approved merchant {$merchant->business_name}");

        return back()->with('success', "Merchant {$merchant->business_name} approved.");
    }

    public function reject(Request $request, Merchant $merchant): RedirectResponse
    {
        $this->authorize('reject', $merchant);
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'max:500']]);

        $merchant->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'],
        ]);

        AuditLogger::log('merchant_rejected', 'merchants', $merchant, null, ['status' => 'rejected'], "Rejected merchant {$merchant->business_name}");

        return back()->with('success', 'Merchant application rejected.');
    }

    public function storeAddress(Request $request, Merchant $merchant): RedirectResponse
    {
        $this->authorize('update', $merchant);
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'contact_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:1000'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('is_default')) {
            $merchant->addresses()->update(['is_default' => false]);
        }

        $merchant->addresses()->create([
            'label' => $validated['label'],
            'contact_name' => $validated['contact_name'],
            'phone' => $validated['phone'],
            'address' => $validated['address'],
            'is_default' => $request->boolean('is_default'),
        ]);

        return back()->with('success', 'Pickup address added.');
    }

    public function destroy(Request $request, Merchant $merchant): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $merchant);
        $merchant->delete();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Merchant archived.']);
        }

        return $this->safeRedirect($request, route('merchants.index'))->with('success', 'Merchant archived.');
    }
}
