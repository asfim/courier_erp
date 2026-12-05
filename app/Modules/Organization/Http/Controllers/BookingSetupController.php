<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Location\Models\District;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingSetupController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        if (
            $user->hasAnyRole(['Merchant', 'Customer'])
            || (! $user->can('companies.view') && ! $user->can('branches.view') && ! $user->can('merchants.view'))
        ) {
            abort(403);
        }

        $canViewCompanies = $user->can('companies.view');
        $canViewBranches = $user->can('branches.view');
        $canViewMerchants = $user->can('merchants.view');

        $allowedTabs = [];
        if ($canViewCompanies) {
            $allowedTabs[] = 'companies';
        }
        if ($canViewBranches) {
            $allowedTabs[] = 'branches';
        }
        if ($canViewMerchants) {
            $allowedTabs[] = 'merchants';
        }

        $requestedTab = $request->string('tab')->toString();
        $activeTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : $allowedTabs[0];

        $companies = $canViewCompanies
            ? Company::query()
                ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('id', $user->company_id ?? -1))
                ->when($request->filled('company_search'), function ($q) use ($request): void {
                    $term = '%'.$request->string('company_search')->toString().'%';
                    $q->where(fn ($sub) => $sub
                        ->where('name', 'like', $term)
                        ->orWhere('code', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term));
                })
                ->when($request->filled('company_status'), fn ($q) => $q->where('status', $request->string('company_status')->toString()))
                ->withCount(['branches', 'merchants'])
                ->orderBy('name')
                ->paginate(15, ['*'], 'companies_page')
                ->withQueryString()
            : collect();

        $branches = $canViewBranches
            ? Branch::query()
                ->accessibleBy($user)
                ->with(['company:id,name,code', 'manager:id,name'])
                ->when($request->filled('branch_company_id') && $user->canAccessCompany((int) $request->input('branch_company_id')), fn ($q) => $q->where('company_id', (int) $request->input('branch_company_id')))
                ->when($request->filled('branch_type'), fn ($q) => $q->where('branch_type', $request->string('branch_type')->toString()))
                ->when($request->filled('branch_status'), fn ($q) => $q->where('operating_status', $request->string('branch_status')->toString()))
                ->when($request->filled('branch_search'), function ($q) use ($request): void {
                    $term = '%'.$request->string('branch_search')->toString().'%';
                    $q->where(fn ($sub) => $sub
                        ->where('name', 'like', $term)
                        ->orWhere('code', 'like', $term)
                        ->orWhere('district', 'like', $term)
                        ->orWhere('area', 'like', $term)
                        ->orWhere('phone', 'like', $term));
                })
                ->orderBy('name')
                ->paginate(15, ['*'], 'branches_page')
                ->withQueryString()
            : collect();

        $merchants = $canViewMerchants
            ? Merchant::query()
                ->accessibleBy($user)
                ->with(['company:id,name,code', 'assignedBranch:id,name,code', 'district:id,name'])
                ->withCount('parcels')
                ->when($request->filled('merchant_company_id') && $user->canAccessCompany((int) $request->input('merchant_company_id')), fn ($q) => $q->where('company_id', (int) $request->input('merchant_company_id')))
                ->when($request->filled('merchant_branch_id') && $user->canAccessBranch((int) $request->input('merchant_branch_id')), fn ($q) => $q->where('assigned_branch_id', (int) $request->input('merchant_branch_id')))
                ->when($request->filled('merchant_status'), fn ($q) => $q->where('status', $request->string('merchant_status')->toString()))
                ->when($request->filled('merchant_search'), function ($q) use ($request): void {
                    $term = '%'.$request->string('merchant_search')->toString().'%';
                    $q->where(fn ($sub) => $sub
                        ->where('business_name', 'like', $term)
                        ->orWhere('merchant_code', 'like', $term)
                        ->orWhere('owner_name', 'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhere('email', 'like', $term));
                })
                ->latest('id')
                ->paginate(15, ['*'], 'merchants_page')
                ->withQueryString()
            : collect();

        return view('modules.booking_setup.index', [
            'activeTab' => $activeTab,
            'canViewCompanies' => $canViewCompanies,
            'canViewBranches' => $canViewBranches,
            'canViewMerchants' => $canViewMerchants,
            'companies' => $companies,
            'branches' => $branches,
            'merchants' => $merchants,
            'allCompanies' => $this->scopeService->accessibleCompanies($user),
            'allBranches' => $this->scopeService->accessibleBranches($user),
            'districts' => District::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
