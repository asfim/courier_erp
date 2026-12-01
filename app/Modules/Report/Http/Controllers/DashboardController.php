<?php

namespace App\Modules\Report\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Report\Services\DashboardQueryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardQueryService $dashboardService,
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->authorize('dashboard.view');

        $filters = $this->dashboardService->resolveFilters($user, $request->only([
            'date_preset',
            'from_date',
            'to_date',
            'company_id',
            'branch_id',
            'merchant_id',
        ]));

        $data = $this->dashboardService->getDashboardData($user, $filters);

        return view('modules.dashboard.index', [
            'user' => $user,
            'filters' => $filters,
            'data' => $data,
            'filterCompanies' => $this->scopeService->accessibleCompanies($user),
            'filterBranches' => $this->scopeService->accessibleBranches($user, $filters['company_id']),
        ]);
    }
}
