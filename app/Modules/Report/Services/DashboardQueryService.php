<?php

namespace App\Modules\Report\Services;

use App\Models\User;
use App\Modules\Identity\Models\AuditLog;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardQueryService
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    /**
     * Resolve validated date window and authorized company/branch filters.
     *
     * @return array<string, mixed>
     */
    public function resolveFilters(User $user, array $input): array
    {
        $preset = $input['date_preset'] ?? 'this_month';
        $now = now();

        [$start, $end] = match ($preset) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'last_7_days' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'custom' => [
                ! empty($input['from_date']) ? Carbon::parse($input['from_date'])->startOfDay() : $now->copy()->startOfMonth(),
                ! empty($input['to_date']) ? Carbon::parse($input['to_date'])->endOfDay() : $now->copy()->endOfDay(),
            ],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
        };

        $requestedCompanyId = ! empty($input['company_id']) ? (int) $input['company_id'] : null;
        if ($user->isSuperAdmin()) {
            $companyId = $requestedCompanyId;
        } else {
            $companyId = $user->company_id ? (int) $user->company_id : null;
        }

        $requestedBranchId = ! empty($input['branch_id']) ? (int) $input['branch_id'] : null;
        $accessibleBranchIds = $user->accessibleBranchIds();

        if ($requestedBranchId && in_array($requestedBranchId, $accessibleBranchIds, true)) {
            $branchIds = [$requestedBranchId];
            $selectedBranchId = $requestedBranchId;
        } else {
            $selectedBranchId = null;
            $branchIds = $accessibleBranchIds;
        }

        return [
            'date_preset' => $preset,
            'from_date' => $start->toDateString(),
            'to_date' => $end->toDateString(),
            'start' => $start,
            'end' => $end,
            'company_id' => $companyId,
            'branch_id' => $selectedBranchId,
            'branch_ids' => $branchIds,
            'merchant_id' => ! empty($input['merchant_id']) ? (int) $input['merchant_id'] : null,
        ];
    }

    /**
     * Build real database-backed KPI metrics & Chart.js series for the authorized scope.
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(User $user, array $filters): array
    {
        $variant = $this->scopeService->dashboardVariant($user);
        $canViewFinancials = $user->canViewFinancialData($filters['branch_id']);
        $companyId = $filters['company_id'];
        $branchIds = $filters['branch_ids'];
        $start = $filters['start'];
        $end = $filters['end'];

        $branchQuery = Branch::query();
        if ($companyId) {
            $branchQuery->where('company_id', $companyId);
        }
        if (! $user->isSuperAdmin()) {
            $branchQuery->whereIn('id', $branchIds === [] ? [-1] : $branchIds);
        } elseif ($filters['branch_id']) {
            $branchQuery->where('id', $filters['branch_id']);
        }

        $totalBranches = (clone $branchQuery)->where('operating_status', 'active')->count();

        $deliveryAgentQuery = User::query()
            ->role('Delivery Man')
            ->where('status', 'active');
        if ($companyId) {
            $deliveryAgentQuery->where('company_id', $companyId);
        }
        if (! $user->isSuperAdmin() || $filters['branch_id']) {
            $deliveryAgentQuery->whereIn('primary_branch_id', $branchIds === [] ? [-1] : $branchIds);
        }
        $totalDeliveryAgents = $deliveryAgentQuery->count();

        $totalMerchants = $this->safeCount('merchants', $companyId, $branchIds, $filters['branch_id'], $user);
        $totalCustomers = $this->safeCount('customers', $companyId, $branchIds, $filters['branch_id'], $user);

        $parcelStats = $this->parcelCounts($user, $filters);
        $financialStats = $canViewFinancials
            ? $this->financialMetrics($user, $filters)
            : $this->zeroFinancialMetrics();

        // Phase 1 real database organizational & security telemetry
        $staffQuery = User::query()->where('status', 'active');
        if ($companyId) {
            $staffQuery->where('company_id', $companyId);
        }
        if (! $user->isSuperAdmin() || $filters['branch_id']) {
            $staffQuery->whereIn('primary_branch_id', $branchIds === [] ? [-1] : $branchIds);
        }
        $activeUsersCount = $staffQuery->count();

        $companiesCount = $user->isSuperAdmin()
            ? Company::query()->where('status', 'active')->count()
            : ($companyId ? 1 : 0);

        $recentAudits = AuditLog::query()
            ->with('user:id,name,email')
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->when(! $user->isSuperAdmin() && ! $user->hasCompanyWideScope(), fn ($q) => $q->whereIn('branch_id', $branchIds === [] ? [-1] : $branchIds))
            ->when($variant === 'delivery_man' || $variant === 'pickup_agent' || $variant === 'customer', fn ($q) => $q->where('user_id', $user->id))
            ->whereBetween('created_at', [$start, $end])
            ->latest('created_at')
            ->limit(8)
            ->get();

        $charts = $this->buildCharts($user, $filters, $parcelStats, $canViewFinancials);
        $deliveryManStats = $variant === 'delivery_man' ? $this->deliveryManStats($user) : null;
        $merchantWalletStats = $variant === 'merchant' ? $this->merchantWalletStats($user) : null;

        return [
            'variant' => $variant,
            'can_view_financials' => $canViewFinancials,
            'delivery_man_stats' => $deliveryManStats,
            'merchant_wallet_stats' => $merchantWalletStats,
            'kpis' => array_merge($parcelStats, $financialStats, [
                'total_merchants' => $totalMerchants,
                'total_customers' => $totalCustomers,
                'total_branches' => $totalBranches,
                'total_delivery_agents' => $totalDeliveryAgents,
                'active_users' => $activeUsersCount,
                'total_companies' => $companiesCount,
            ]),
            'charts' => $charts,
            'recent_audits' => $recentAudits,
            'branch_breakdown' => (clone $branchQuery)
                ->with(['company:id,name,code', 'manager:id,name'])
                ->withCount('primaryUsers')
                ->orderBy('name')
                ->limit(10)
                ->get(),
            'recent_logins' => LoginHistory::query()
                ->when($variant !== 'executive', fn ($q) => $q->where('user_id', $user->id))
                ->latest('logged_in_at')
                ->limit(6)
                ->get(),
        ];
    }

    private function safeCount(string $table, ?int $companyId, array $branchIds, ?int $selectedBranchId, User $user): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        $query = DB::table($table);
        if (Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        if ($companyId && Schema::hasColumn($table, 'company_id')) {
            $query->where('company_id', $companyId);
        }
        $branchCol = Schema::hasColumn($table, 'branch_id')
            ? 'branch_id'
            : (Schema::hasColumn($table, 'assigned_branch_id') ? 'assigned_branch_id' : null);

        if (($selectedBranchId || (! $user->isSuperAdmin() && ! $user->hasCompanyWideScope())) && $branchCol) {
            $query->whereIn($branchCol, $branchIds === [] ? [-1] : $branchIds);
        }

        return (int) $query->count();
    }

    /**
     * @return array<string, int>
     */
    private function parcelCounts(User $user, array $filters): array
    {
        $zero = [
            'total_parcels' => 0,
            'today_bookings' => 0,
            'pending_parcels' => 0,
            'picked_up' => 0,
            'in_transit' => 0,
            'at_hub' => 0,
            'out_for_delivery' => 0,
            'delivered' => 0,
            'partial_delivered' => 0,
            'failed_delivery' => 0,
            'returned' => 0,
            'cancelled' => 0,
            'on_hold' => 0,
        ];

        if (! Schema::hasTable('parcels')) {
            return $zero;
        }

        $query = $this->scopedParcelBaseQuery($user, $filters);

        $grouped = (clone $query)
            ->selectRaw('current_status, COUNT(*) as aggregate')
            ->groupBy('current_status')
            ->pluck('aggregate', 'current_status')
            ->all();

        $total = (int) array_sum($grouped);
        $todayBookings = (int) (clone $query)->whereDate('created_at', now()->toDateString())->count();

        return [
            'total_parcels' => $total,
            'today_bookings' => $todayBookings,
            'pending_parcels' => (int) (($grouped['Booking Created'] ?? 0) + ($grouped['Pickup Requested'] ?? 0) + ($grouped['Pickup Assigned'] ?? 0)),
            'picked_up' => (int) ($grouped['Picked Up'] ?? 0),
            'in_transit' => (int) (($grouped['Dispatched to Hub'] ?? 0) + ($grouped['Dispatched to Destination Hub'] ?? 0)),
            'at_hub' => (int) (($grouped['Received at Hub'] ?? 0) + ($grouped['Sorting in Progress'] ?? 0) + ($grouped['Sorting Completed'] ?? 0) + ($grouped['Received at Destination Hub'] ?? 0)),
            'out_for_delivery' => (int) ($grouped['Out for Delivery'] ?? 0),
            'delivered' => (int) ($grouped['Delivered'] ?? 0),
            'partial_delivered' => (int) ($grouped['Partial Delivered'] ?? 0),
            'failed_delivery' => (int) ($grouped['Delivery Failed'] ?? 0),
            'returned' => (int) ($grouped['Returned to Merchant'] ?? 0),
            'cancelled' => (int) ($grouped['Cancelled'] ?? 0),
            'on_hold' => (int) ($grouped['On Hold'] ?? 0),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function zeroFinancialMetrics(): array
    {
        return [
            'total_cod_collection' => '0.00',
            'total_merchant_payable' => '0.00',
            'total_settled_amount' => '0.00',
            'total_delivery_revenue' => '0.00',
            'total_expenses' => '0.00',
            'gross_profit' => '0.00',
            'net_profit' => '0.00',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function financialMetrics(User $user, array $filters): array
    {
        $metrics = $this->zeroFinancialMetrics();

        if (Schema::hasTable('cod_collections')) {
            $cod = DB::table('cod_collections')
                ->whereBetween('collected_at', [$filters['start'], $filters['end']])
                ->when($filters['company_id'], fn ($q) => $q->where('company_id', $filters['company_id']))
                ->when($filters['branch_id'] || ! $user->isSuperAdmin(), fn ($q) => $q->whereIn('branch_id', $filters['branch_ids'] === [] ? [-1] : $filters['branch_ids']))
                ->sum('collected_amount');
            $metrics['total_cod_collection'] = number_format((float) $cod, 2, '.', '');
        }

        if (Schema::hasTable('merchant_wallets')) {
            $payable = DB::table('merchant_wallets')
                ->when($filters['company_id'], fn ($q) => $q->where('company_id', $filters['company_id']))
                ->sum('available_balance');
            $metrics['total_merchant_payable'] = number_format((float) $payable, 2, '.', '');
        }

        if (Schema::hasTable('merchant_settlements')) {
            $settled = DB::table('merchant_settlements')
                ->whereIn('status', ['completed', 'partially_paid'])
                ->whereBetween('payment_date', [$filters['start'], $filters['end']])
                ->when($filters['company_id'], fn ($q) => $q->where('company_id', $filters['company_id']))
                ->sum('paid_amount');
            $metrics['total_settled_amount'] = number_format((float) $settled, 2, '.', '');
        }

        if (Schema::hasTable('incomes')) {
            $rev = DB::table('incomes')
                ->whereDate('income_date', '>=', $filters['start']->toDateString())
                ->whereDate('income_date', '<=', $filters['end']->toDateString())
                ->when($filters['company_id'], fn ($q) => $q->where('company_id', $filters['company_id']))
                ->when($filters['branch_id'] || ! $user->isSuperAdmin(), fn ($q) => $q->whereIn('branch_id', $filters['branch_ids'] === [] ? [-1] : $filters['branch_ids']))
                ->sum('amount');
            $metrics['total_delivery_revenue'] = number_format((float) $rev, 2, '.', '');
        }

        if (Schema::hasTable('expenses')) {
            $exp = DB::table('expenses')
                ->whereDate('expense_date', '>=', $filters['start']->toDateString())
                ->whereDate('expense_date', '<=', $filters['end']->toDateString())
                ->when($filters['company_id'], fn ($q) => $q->where('company_id', $filters['company_id']))
                ->when($filters['branch_id'] || ! $user->isSuperAdmin(), fn ($q) => $q->whereIn('branch_id', $filters['branch_ids'] === [] ? [-1] : $filters['branch_ids']))
                ->sum('amount');
            $metrics['total_expenses'] = number_format((float) $exp, 2, '.', '');
        }

        $gross = bcsub($metrics['total_delivery_revenue'], $metrics['total_expenses'], 2);
        $metrics['gross_profit'] = $gross;
        $metrics['net_profit'] = $gross;

        return $metrics;
    }

    /**
     * Build real DB Chart.js datasets (daily trends, status distribution, branch activity, revenue/expense).
     *
     * @return array<string, mixed>
     */
    private function buildCharts(User $user, array $filters, array $parcelStats, bool $canViewFinancials): array
    {
        $days = [];
        $cursor = $filters['start']->copy()->startOfDay();
        $endDay = $filters['end']->copy()->startOfDay();
        if ($cursor->diffInDays($endDay) > 31) {
            $cursor = $endDay->copy()->subDays(30);
        }

        while ($cursor->lte($endDay)) {
            $days[] = $cursor->toDateString();
            $cursor->addDay();
        }

        $dailyBookings = array_fill_keys($days, 0);
        $dailyDelivered = array_fill_keys($days, 0);
        $dailyReturned = array_fill_keys($days, 0);

        if (Schema::hasTable('parcels')) {
            $rows = $this->scopedParcelBaseQuery($user, $filters)
                ->selectRaw('DATE(created_at) as day, current_status, COUNT(*) as total')
                ->groupBy('day', 'current_status')
                ->get();

            foreach ($rows as $row) {
                if (isset($dailyBookings[$row->day])) {
                    $dailyBookings[$row->day] += (int) $row->total;
                    if ($row->current_status === 'Delivered') {
                        $dailyDelivered[$row->day] += (int) $row->total;
                    }
                    if ($row->current_status === 'Returned to Merchant') {
                        $dailyReturned[$row->day] += (int) $row->total;
                    }
                }
            }
        }

        // Branch staffing & activity distribution from real Phase 1 tables
        $branchRows = Branch::query()
            ->accessibleBy($user)
            ->when($filters['company_id'], fn ($q) => $q->where('company_id', $filters['company_id']))
            ->withCount('primaryUsers')
            ->orderBy('name')
            ->limit(8)
            ->get();

        // Login activity over last 7 days from login_histories
        $loginLabels = [];
        $loginSuccess = [];
        $loginFailed = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $loginLabels[] = Carbon::parse($day)->format('d M');
            $loginSuccess[] = LoginHistory::query()
                ->whereDate('logged_in_at', $day)
                ->where('status', 'success')
                ->when(! $user->hasCompanyWideScope() && ! $user->isSuperAdmin(), fn ($q) => $q->where('user_id', $user->id))
                ->count();
            $loginFailed[] = LoginHistory::query()
                ->whereDate('logged_in_at', $day)
                ->whereIn('status', ['failed', 'locked', '2fa_failed'])
                ->when(! $user->hasCompanyWideScope() && ! $user->isSuperAdmin(), fn ($q) => $q->where('user_id', $user->id))
                ->count();
        }

        $monthLabels = [];
        $monthlyRevenue = [];
        $monthlyExpense = [];
        for ($m = 5; $m >= 0; $m--) {
            $monthStart = now()->subMonthsNoOverflow($m)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();
            $monthLabels[] = $monthStart->format('M Y');

            if ($canViewFinancials) {
                $rev = Schema::hasTable('incomes')
                    ? (float) DB::table('incomes')
                        ->whereDate('income_date', '>=', $monthStart->toDateString())
                        ->whereDate('income_date', '<=', $monthEnd->toDateString())
                        ->when($filters['company_id'], fn ($q) => $q->where('company_id', $filters['company_id']))
                        ->sum('amount')
                    : 0.0;

                $exp = Schema::hasTable('expenses')
                    ? (float) DB::table('expenses')
                        ->whereDate('expense_date', '>=', $monthStart->toDateString())
                        ->whereDate('expense_date', '<=', $monthEnd->toDateString())
                        ->when($filters['company_id'], fn ($q) => $q->where('company_id', $filters['company_id']))
                        ->sum('amount')
                    : 0.0;

                $monthlyRevenue[] = round($rev, 2);
                $monthlyExpense[] = round($exp, 2);
            }
        }

        return [
            'daily_labels' => array_map(fn ($d) => Carbon::parse($d)->format('d M'), $days),
            'daily_bookings' => array_values($dailyBookings),
            'daily_delivered' => array_values($dailyDelivered),
            'daily_returned' => array_values($dailyReturned),
            'status_distribution' => [
                'Pending' => $parcelStats['pending_parcels'],
                'Picked Up' => $parcelStats['picked_up'],
                'In Transit' => $parcelStats['in_transit'],
                'At Hub' => $parcelStats['at_hub'],
                'Out for Delivery' => $parcelStats['out_for_delivery'],
                'Delivered' => $parcelStats['delivered'],
                'Failed' => $parcelStats['failed_delivery'],
                'Returned' => $parcelStats['returned'],
                'Cancelled' => $parcelStats['cancelled'],
            ],
            'branch_labels' => $branchRows->pluck('name')->all(),
            'branch_staff_counts' => $branchRows->pluck('primary_users_count')->all(),
            'login_labels' => $loginLabels,
            'login_success' => $loginSuccess,
            'login_failed' => $loginFailed,
            'monthly_finance_labels' => $monthLabels,
            'monthly_revenue' => $monthlyRevenue,
            'monthly_expense' => $monthlyExpense,
        ];
    }

    private function scopedParcelBaseQuery(User $user, array $filters): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('parcels')->whereNull('deleted_at');

        if ($user->hasRole('Merchant')) {
            $merchantId = $user->merchant?->id ?? -1;

            return $query->where('merchant_id', $merchantId)->whereBetween('created_at', [$filters['start'], $filters['end']]);
        }

        if ($user->hasRole('Customer')) {
            $customerId = $user->customer?->id ?? -1;

            return $query->where('customer_id', $customerId)->whereBetween('created_at', [$filters['start'], $filters['end']]);
        }

        if ($user->hasRole('Delivery Man')) {
            if (! Schema::hasTable('delivery_assignments')) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereExists(function ($sub) use ($user): void {
                $sub->selectRaw('1')
                    ->from('delivery_assignments')
                    ->whereColumn('delivery_assignments.parcel_id', 'parcels.id')
                    ->where('delivery_assignments.delivery_agent_id', $user->id);
            })->whereBetween('created_at', [$filters['start'], $filters['end']]);
        }

        if ($filters['company_id']) {
            $query->where('company_id', $filters['company_id']);
        }
        if ($filters['branch_id'] || (! $user->isSuperAdmin() && ! $user->hasCompanyWideScope())) {
            $ids = $filters['branch_ids'] === [] ? [-1] : $filters['branch_ids'];
            $query->where(fn ($q) => $q->whereIn('origin_branch_id', $ids)->orWhereIn('destination_branch_id', $ids));
        }
        if ($filters['merchant_id']) {
            $query->where('merchant_id', $filters['merchant_id']);
        }

        return $query->whereBetween('created_at', [$filters['start'], $filters['end']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function deliveryManStats(User $user): array
    {
        if (! Schema::hasTable('delivery_assignments')) {
            return [];
        }

        $today = now()->toDateString();
        $base = DB::table('delivery_assignments')->where('delivery_agent_id', $user->id);

        $codCollected = Schema::hasTable('delivery_collections')
            ? (string) DB::table('delivery_collections')->where('delivery_agent_id', $user->id)->sum('collected_amount')
            : '0.00';

        $cashSubmitted = Schema::hasTable('delivery_collections')
            ? (string) DB::table('delivery_collections')->where('delivery_agent_id', $user->id)->whereIn('status', ['submitted', 'verified'])->sum('collected_amount')
            : '0.00';

        $cashDue = bcsub(number_format((float) $codCollected, 2, '.', ''), number_format((float) $cashSubmitted, 2, '.', ''), 2);

        return [
            'today_assigned' => (clone $base)->whereDate('scheduled_date', $today)->count(),
            'pending_delivery' => (clone $base)->where('is_active', true)->whereIn('status', ['assigned', 'reattempt_scheduled'])->count(),
            'out_for_delivery' => (clone $base)->where('is_active', true)->where('status', 'out_for_delivery')->count(),
            'delivered' => (clone $base)->where('status', 'delivered')->count(),
            'partial_delivered' => (clone $base)->where('status', 'partial_delivered')->count(),
            'failed' => (clone $base)->where('status', 'failed')->count(),
            'cod_collected' => number_format((float) $codCollected, 2, '.', ''),
            'cash_submitted' => number_format((float) $cashSubmitted, 2, '.', ''),
            'cash_due' => $cashDue,
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function merchantWalletStats(User $user): ?array
    {
        if (! $user->merchant || ! Schema::hasTable('merchant_wallets')) {
            return null;
        }

        $wallet = DB::table('merchant_wallets')
            ->where('merchant_id', $user->merchant->id)
            ->first();

        return [
            'available_balance' => number_format((float) ($wallet->available_balance ?? 0), 2, '.', ''),
            'pending_settlement_balance' => number_format((float) ($wallet->pending_settlement_balance ?? 0), 2, '.', ''),
            'total_cod_credited' => number_format((float) ($wallet->total_cod_credited ?? 0), 2, '.', ''),
            'total_charges_debited' => number_format((float) ($wallet->total_charges_debited ?? 0), 2, '.', ''),
            'total_settled' => number_format((float) ($wallet->total_settled ?? 0), 2, '.', ''),
        ];
    }
}
