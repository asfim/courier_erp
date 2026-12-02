<?php

namespace App\Modules\Report\Services;

use App\Models\User;
use App\Modules\Accounting\Models\Expense;
use App\Modules\Cod\Models\BranchCashDeposit;
use App\Modules\Cod\Models\CodCollection;
use App\Modules\Customer\Models\CustomerFeedback;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Models\DeliveryAttempt;
use App\Modules\Delivery\Models\ProofOfDelivery;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleFuelLog;
use App\Modules\Fleet\Models\VehicleMaintenance;
use App\Modules\Fleet\Models\VehicleTrip;
use App\Modules\HR\Models\Attendance;
use App\Modules\HR\Models\Payroll;
use App\Modules\Hub\Models\Bag;
use App\Modules\Hub\Models\ParcelTransfer;
use App\Modules\Integration\Models\WebhookDelivery;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Models\ParcelScan;
use App\Modules\Pickup\Models\PickupRequest;
use App\Modules\ReturnExchange\Models\ExchangeOrder;
use App\Modules\ReturnExchange\Models\ReturnRequest;
use App\Modules\Settlement\Models\MerchantSettlement;
use App\Modules\Settlement\Models\MerchantWallet;
use App\Modules\Support\Models\SupportTicket;
use App\Support\Money\Money;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class ReportingService
{
    /**
     * Catalog of 26 parameterized operational, financial, HR, fleet, support & integration reports.
     *
     * @var array<string, array<string, mixed>>
     */
    public const CATALOG = [
        // Parcel & Booking (5)
        'parcel_booking_register' => ['title' => 'Parcel Booking Register', 'category' => 'Parcel & Booking', 'permission' => 'parcels.view', 'merchant_allowed' => true, 'group' => 'parcel', 'description' => 'Detailed parcel log with origin/destination branches, COD, fees, and current status.'],
        'parcel_status_summary' => ['title' => 'Parcel Status Pipeline Summary', 'category' => 'Parcel & Booking', 'permission' => 'parcels.view', 'merchant_allowed' => true, 'group' => 'parcel', 'description' => 'Volume, weight, COD value, and charges grouped across parcel lifecycle statuses.'],
        'branch_wise_parcel_volume' => ['title' => 'Branch-Wise Parcel Volume', 'category' => 'Parcel & Booking', 'permission' => 'parcels.view', 'merchant_allowed' => false, 'group' => 'parcel', 'description' => 'Origin branch throughput, delivered counts, and gross COD / revenue contribution.'],
        'booking_source_analytics' => ['title' => 'Booking Source Analytics', 'category' => 'Parcel & Booking', 'permission' => 'parcels.view', 'merchant_allowed' => true, 'group' => 'parcel', 'description' => 'Channel comparison across Web, Bulk CSV, REST API, WooCommerce, and Shopify.'],
        'aged_undelivered_parcels' => ['title' => 'Aged Undelivered Parcels (>72h)', 'category' => 'Parcel & Booking', 'permission' => 'parcels.view', 'merchant_allowed' => true, 'group' => 'parcel', 'description' => 'Open parcels older than 72 hours still pending final delivery, return, or cancellation.'],

        // Pickup, Hub & Scanning (4)
        'pickup_request_performance' => ['title' => 'Pickup Request Turnaround Report', 'category' => 'Pickup & Hub Operations', 'permission' => 'pickups.view', 'merchant_allowed' => true, 'group' => 'pickup_hub', 'description' => 'Pickup schedules, estimated vs actual parcel counts, weights, and commissions.'],
        'hub_transfer_manifest' => ['title' => 'Inter-Branch Transfer Manifests', 'category' => 'Pickup & Hub Operations', 'permission' => 'hubs.view', 'merchant_allowed' => false, 'group' => 'pickup_hub', 'description' => 'Hub-to-hub and branch transfers with expected, received, missing, and damaged counts.'],
        'bag_packing_utilization' => ['title' => 'Bag & Sack Utilization Report', 'category' => 'Pickup & Hub Operations', 'permission' => 'hubs.view', 'merchant_allowed' => false, 'group' => 'pickup_hub', 'description' => 'Consolidated bag manifests, seal verification numbers, parcel loads, and total weight.'],
        'barcode_scan_audit' => ['title' => 'Barcode & QR Scan Activity Log', 'category' => 'Pickup & Hub Operations', 'permission' => 'hubs.view', 'merchant_allowed' => false, 'group' => 'pickup_hub', 'description' => 'Facility scan trail showing operator, scan method, branch/hub, and timestamp.'],

        // Delivery, POD & Returns (4)
        'delivery_agent_performance' => ['title' => 'Delivery Agent Performance & Commission', 'category' => 'Delivery & Reverse Logistics', 'permission' => 'deliveries.view', 'merchant_allowed' => false, 'group' => 'delivery_return', 'description' => 'Rider-level assignment counts, successful deliveries, failed attempts, and earned commissions.'],
        'failed_delivery_reasons' => ['title' => 'Failed Delivery & Reattempt Analysis', 'category' => 'Delivery & Reverse Logistics', 'permission' => 'deliveries.view', 'merchant_allowed' => false, 'group' => 'delivery_return', 'description' => 'Root-cause breakdown of unsuccessful delivery attempts for route optimization.'],
        'pod_verification_audit' => ['title' => 'POD Compliance & Verification Audit', 'category' => 'Delivery & Reverse Logistics', 'permission' => 'deliveries.view', 'merchant_allowed' => false, 'group' => 'delivery_return', 'description' => 'Audit of OTP checks, digital signatures, photos, and GPS coordinates captured at drop-off.'],
        'return_exchange_register' => ['title' => 'Return & Exchange Orders Register', 'category' => 'Delivery & Reverse Logistics', 'permission' => 'returns.view', 'merchant_allowed' => true, 'group' => 'delivery_return', 'description' => 'Combined reverse-logistics log covering return requests and linked exchange shipments.'],

        // COD, Settlements & Accounting (6)
        'cod_collection_register' => ['title' => 'COD Collection & Reconciliation Register', 'category' => 'COD, Wallets & Finance', 'permission' => 'cod.view', 'merchant_allowed' => true, 'group' => 'finance', 'description' => 'Expected vs collected COD cash per parcel including adjustment and deposit status.'],
        'rider_cash_in_hand' => ['title' => 'Rider Cash Deposit Reconciliation', 'category' => 'COD, Wallets & Finance', 'permission' => 'cod.view', 'merchant_allowed' => false, 'group' => 'finance', 'description' => 'Agent cash deposits declared vs branch manager verified totals and discrepancies.'],
        'merchant_wallet_balances' => ['title' => 'Merchant Wallet Balances & Liabilities', 'category' => 'COD, Wallets & Finance', 'permission' => 'settlements.view', 'merchant_allowed' => true, 'group' => 'finance', 'description' => 'Current merchant wallet COD credits, fee debits, settled payouts, and available balance.'],
        'merchant_settlement_register' => ['title' => 'Merchant Settlement & Payout Register', 'category' => 'COD, Wallets & Finance', 'permission' => 'settlements.view', 'merchant_allowed' => true, 'group' => 'finance', 'description' => 'Settlement statements detailing total COD, service deductions, net payable, and paid amounts.'],
        'delivery_revenue_summary' => ['title' => 'Delivery Charge Revenue by Zone', 'category' => 'COD, Wallets & Finance', 'permission' => 'financials.view', 'merchant_allowed' => false, 'group' => 'finance', 'description' => 'Fee breakdown across pricing zones covering base, weight, COD, add-ons, and discounts.'],
        'expense_voucher_register' => ['title' => 'Operating Expense Voucher Register', 'category' => 'COD, Wallets & Finance', 'permission' => 'accounting.view', 'merchant_allowed' => false, 'group' => 'finance', 'description' => 'GL-posted operating, fuel, maintenance, and payroll disbursement expenses by category.'],

        // Merchant, Customer & Support (4)
        'merchant_performance_ranking' => ['title' => 'Merchant Volume & COD Value Ranking', 'category' => 'Merchants, Support & API', 'permission' => 'merchants.view', 'merchant_allowed' => false, 'group' => 'crm_support', 'description' => 'Merchant scorecard ranked by shipment volume, delivery completion rate, and COD value.'],
        'customer_feedback_ratings' => ['title' => 'Customer Feedback & CSAT Ratings', 'category' => 'Merchants, Support & API', 'permission' => 'customers.view', 'merchant_allowed' => false, 'group' => 'crm_support', 'description' => 'Customer portal ratings, feedback inquiries, and complaint resolution responses.'],
        'support_ticket_sla' => ['title' => 'Support Helpdesk & SLA Compliance', 'category' => 'Merchants, Support & API', 'permission' => 'support.view', 'merchant_allowed' => true, 'group' => 'crm_support', 'description' => 'Ticket backlog, priority SLA targets, response compliance, and breach indicators.'],
        'api_webhook_delivery_health' => ['title' => 'Outbound Webhook Delivery Health', 'category' => 'Merchants, Support & API', 'permission' => 'api_webhooks.view', 'merchant_allowed' => true, 'group' => 'crm_support', 'description' => 'Signed webhook dispatch log with HTTP status codes, attempts, and failure diagnostics.'],

        // HR & Fleet (3)
        'employee_attendance_register' => ['title' => 'Staff Attendance & Hours Summary', 'category' => 'HR & Fleet Operations', 'permission' => 'hr.view', 'merchant_allowed' => false, 'group' => 'hr_fleet', 'description' => 'Employee attendance status counts (present, late, leave) and cumulative worked hours.'],
        'monthly_payroll_summary' => ['title' => 'Monthly Payroll & Advance Recovery', 'category' => 'HR & Fleet Operations', 'permission' => 'hr.view', 'merchant_allowed' => false, 'group' => 'hr_fleet', 'description' => 'Payroll register showing basic pay, allowances, field commissions, advance recovery, and net pay.'],
        'fleet_trip_fuel_cost' => ['title' => 'Fleet Trip Distance & Cost Summary', 'category' => 'HR & Fleet Operations', 'permission' => 'fleet.view', 'merchant_allowed' => false, 'group' => 'hr_fleet', 'description' => 'Per-vehicle trip count, distance traveled, fuel expenses, and maintenance/accident costs.'],
    ];

    public function __construct(
        private readonly DashboardQueryService $dashboardService,
    ) {}

    public function canAccessReport(User $user, string $reportKey): bool
    {
        if (! $user->can('reports.view')) {
            return false;
        }

        $meta = self::CATALOG[$reportKey] ?? null;
        if (! $meta) {
            return false;
        }

        if ($user->hasAnyRole(['Merchant', 'Customer']) && ! ($meta['merchant_allowed'] ?? false)) {
            return false;
        }

        return $user->isSuperAdmin() || $user->can($meta['permission']);
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function availableCatalogGrouped(User $user): array
    {
        $grouped = [];
        foreach (self::CATALOG as $key => $meta) {
            if (! $this->canAccessReport($user, $key)) {
                continue;
            }
            $grouped[$meta['category']][$key] = array_merge($meta, ['key' => $key]);
        }

        return $grouped;
    }

    /**
     * @param  array<string, mixed>  $rawInput
     * @return array{filters: array<string, mixed>, report: array<string, mixed>}
     */
    public function generate(User $user, string $reportKey, array $rawInput = []): array
    {
        if (! $this->canAccessReport($user, $reportKey)) {
            abort(403, 'You are not authorized to access this report.');
        }

        $filters = $this->dashboardService->resolveFilters($user, array_merge(
            ['date_preset' => $rawInput['date_preset'] ?? 'this_month'],
            $rawInput,
        ));
        $filters['status'] = trim((string) ($rawInput['status'] ?? ''));

        $meta = array_merge(self::CATALOG[$reportKey], ['key' => $reportKey]);

        $payload = match ($meta['group']) {
            'parcel' => $this->parcelReports($reportKey, $user, $filters),
            'pickup_hub' => $this->pickupHubReports($reportKey, $user, $filters),
            'delivery_return' => $this->deliveryReturnReports($reportKey, $user, $filters),
            'finance' => $this->financeReports($reportKey, $user, $filters),
            'crm_support' => $this->crmSupportReports($reportKey, $user, $filters),
            'hr_fleet' => $this->hrFleetReports($reportKey, $user, $filters),
            default => ['columns' => [], 'rows' => [], 'totals' => []],
        };

        return [
            'filters' => $filters,
            'report' => array_merge(['meta' => $meta], $payload),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function parcelReports(string $key, User $user, array $filters): array
    {
        $query = Parcel::query()
            ->accessibleBy($user)
            ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
            ->when($filters['branch_id'], fn ($q, $b) => $q->where(fn ($sub) => $sub->where('origin_branch_id', $b)->orWhere('destination_branch_id', $b)))
            ->when($filters['merchant_id'], fn ($q, $m) => $q->where('merchant_id', $m))
            ->when($filters['status'] !== '', fn ($q) => $q->where('current_status', $filters['status']))
            ->whereBetween('created_at', [$filters['start'], $filters['end']]);

        if ($key === 'parcel_booking_register') {
            $rows = [];
            $codTotal = '0.00';
            $feeTotal = '0.00';
            $parcels = $query->with(['originBranch:id,name', 'destinationBranch:id,name', 'merchant:id,business_name', 'charge'])->latest('id')->limit(500)->get();
            foreach ($parcels as $p) {
                $cod = Money::normalize($p->cod_amount);
                $fee = Money::normalize($p->charge?->total_charge ?? '0.00');
                $codTotal = Money::add($codTotal, $cod);
                $feeTotal = Money::add($feeTotal, $fee);
                $rows[] = [
                    $p->tracking_number,
                    $p->invoice_number ?: '-',
                    $p->merchant?->business_name ?? $p->sender_name,
                    $p->originBranch?->name ?? '-',
                    $p->destinationBranch?->name ?? '-',
                    strtoupper($p->booking_source),
                    $cod,
                    $fee,
                    $p->current_status,
                    $p->created_at?->format('Y-m-d H:i'),
                ];
            }

            return [
                'columns' => ['Tracking #', 'Invoice #', 'Merchant / Sender', 'Origin Branch', 'Dest Branch', 'Source', 'COD', 'Total Charge', 'Status', 'Booked At'],
                'rows' => $rows,
                'totals' => ['Records' => count($rows), 'Total COD' => $codTotal, 'Total Charges' => $feeTotal],
            ];
        }

        if ($key === 'parcel_status_summary') {
            $grouped = $query->with('charge')->get()->groupBy('current_status');
            $rows = [];
            $totalCount = 0;
            $totalCod = '0.00';
            foreach ($grouped as $status => $items) {
                $codSum = Money::normalize($items->sum('cod_amount'));
                $feeSum = Money::normalize($items->sum(fn ($p) => (float) ($p->charge?->total_charge ?? 0)));
                $wtSum = number_format((float) $items->sum('weight_kg'), 3, '.', '');
                $totalCount += $items->count();
                $totalCod = Money::add($totalCod, $codSum);
                $rows[] = [$status, $items->count(), $wtSum, $codSum, $feeSum];
            }

            return [
                'columns' => ['Parcel Status', 'Parcel Count', 'Total Weight (KG)', 'Total COD', 'Total Charges'],
                'rows' => $rows,
                'totals' => ['Statuses' => count($rows), 'Total Parcels' => $totalCount, 'Total COD' => $totalCod],
            ];
        }

        if ($key === 'branch_wise_parcel_volume') {
            $grouped = $query->with(['originBranch:id,name', 'charge'])->get()->groupBy('origin_branch_id');
            $rows = [];
            $totalCount = 0;
            foreach ($grouped as $items) {
                $branchName = $items->first()?->originBranch?->name ?? 'Unassigned Branch';
                $delivered = $items->whereIn('current_status', ['Delivered', 'Partial Delivered'])->count();
                $failedOrReturned = $items->whereIn('current_status', ['Delivery Failed', 'Return Completed to Merchant'])->count();
                $totalCount += $items->count();
                $rows[] = [
                    $branchName,
                    $items->count(),
                    $delivered,
                    $failedOrReturned,
                    Money::normalize($items->sum('cod_amount')),
                    Money::normalize($items->sum(fn ($p) => (float) ($p->charge?->total_charge ?? 0))),
                ];
            }

            return [
                'columns' => ['Origin Branch', 'Total Parcels', 'Delivered', 'Failed / Returned', 'Gross COD', 'Charges Total'],
                'rows' => $rows,
                'totals' => ['Branches' => count($rows), 'Total Volume' => $totalCount],
            ];
        }

        if ($key === 'booking_source_analytics') {
            $grouped = $query->with('charge')->get()->groupBy('booking_source');
            $rows = [];
            foreach ($grouped as $source => $items) {
                $rows[] = [
                    strtoupper((string) $source),
                    $items->count(),
                    $items->whereIn('current_status', ['Delivered', 'Partial Delivered'])->count(),
                    Money::normalize($items->sum('cod_amount')),
                    Money::normalize($items->sum(fn ($p) => (float) ($p->charge?->total_charge ?? 0))),
                ];
            }

            return [
                'columns' => ['Booking Source', 'Total Parcels', 'Delivered', 'Total COD', 'Charges Total'],
                'rows' => $rows,
                'totals' => ['Channels' => count($rows)],
            ];
        }

        // aged_undelivered_parcels (>72h open)
        $aged = $query
            ->whereNotIn('current_status', ['Delivered', 'Partial Delivered', 'Cancelled', 'Return Completed to Merchant'])
            ->where('created_at', '<=', now()->subHours(72))
            ->with(['originBranch:id,name', 'merchant:id,business_name'])
            ->orderBy('created_at')
            ->limit(300)
            ->get();

        $rows = [];
        foreach ($aged as $p) {
            $ageHours = $p->created_at ? (int) $p->created_at->diffInHours(now()) : 0;
            $rows[] = [
                $p->tracking_number,
                $p->merchant?->business_name ?? $p->sender_name,
                $p->originBranch?->name ?? '-',
                $p->current_status,
                $ageHours.'h',
                Money::normalize($p->cod_amount),
                $p->created_at?->format('Y-m-d H:i'),
            ];
        }

        return [
            'columns' => ['Tracking #', 'Merchant', 'Origin Branch', 'Current Status', 'Age (Hours)', 'COD Amount', 'Booked At'],
            'rows' => $rows,
            'totals' => ['Aged Open Parcels' => count($rows)],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function pickupHubReports(string $key, User $user, array $filters): array
    {
        if ($key === 'pickup_request_performance') {
            $items = PickupRequest::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['branch_id'], fn ($q, $b) => $q->where('branch_id', $b))
                ->when($filters['merchant_id'], fn ($q, $m) => $q->where('merchant_id', $m))
                ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->whereDate('scheduled_date', '>=', $filters['from_date'])
                ->whereDate('scheduled_date', '<=', $filters['to_date'])
                ->with(['merchant:id,business_name', 'branch:id,name'])
                ->latest('id')
                ->limit(500)
                ->get();

            $rows = [];
            $commissionTotal = '0.00';
            foreach ($items as $p) {
                $comm = Money::normalize($p->pickup_commission ?? '0.00');
                $commissionTotal = Money::add($commissionTotal, $comm);
                $rows[] = [
                    $p->request_number,
                    $p->merchant?->business_name ?? '-',
                    $p->branch?->name ?? '-',
                    Carbon::parse($p->scheduled_date)->toDateString(),
                    $p->estimated_parcel_count,
                    $p->actual_parcel_count ?? 0,
                    number_format((float) ($p->verified_weight_kg ?? 0), 3, '.', ''),
                    $comm,
                    ucfirst(str_replace('_', ' ', $p->status)),
                ];
            }

            return [
                'columns' => ['Request #', 'Merchant', 'Branch', 'Scheduled Date', 'Estimated Pcs', 'Actual Pcs', 'Verified KG', 'Commission', 'Status'],
                'rows' => $rows,
                'totals' => ['Pickups' => count($rows), 'Total Commissions' => $commissionTotal],
            ];
        }

        if ($key === 'hub_transfer_manifest') {
            $transfers = ParcelTransfer::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->whereBetween('created_at', [$filters['start'], $filters['end']])
                ->with(['fromBranch:id,name', 'fromHub:id,name', 'toBranch:id,name', 'toHub:id,name'])
                ->latest('id')
                ->limit(300)
                ->get();

            $rows = [];
            $missingTotal = 0;
            foreach ($transfers as $t) {
                $missingTotal += (int) $t->missing_count;
                $rows[] = [
                    $t->transfer_number,
                    ucfirst(str_replace('_', ' ', $t->transfer_type)),
                    $t->fromHub?->name ?? $t->fromBranch?->name ?? '-',
                    $t->toHub?->name ?? $t->toBranch?->name ?? '-',
                    $t->expected_count,
                    $t->received_count,
                    $t->missing_count,
                    $t->damaged_count,
                    ucfirst($t->status),
                ];
            }

            return [
                'columns' => ['Transfer #', 'Type', 'Origin', 'Destination', 'Expected', 'Received', 'Missing', 'Damaged', 'Status'],
                'rows' => $rows,
                'totals' => ['Transfers' => count($rows), 'Missing Parcels' => $missingTotal],
            ];
        }

        if ($key === 'bag_packing_utilization') {
            $bagQ = Bag::query()
                ->when($filters['branch_id'], fn ($q, $b) => $q->where(fn ($sub) => $sub->where('origin_branch_id', $b)->orWhere('destination_branch_id', $b)))
                ->whereBetween('created_at', [$filters['start'], $filters['end']])
                ->with(['originHub:id,name', 'originBranch:id,name', 'destinationHub:id,name', 'destinationBranch:id,name'])
                ->latest('id')
                ->limit(300);
            $this->applyScope($bagQ, $user, $filters, 'company_id');
            $bags = $bagQ->get();

            $rows = [];
            foreach ($bags as $bag) {
                $rows[] = [
                    $bag->bag_number,
                    $bag->seal_number ?: '-',
                    $bag->originHub?->name ?? $bag->originBranch?->name ?? '-',
                    $bag->destinationHub?->name ?? $bag->destinationBranch?->name ?? '-',
                    $bag->parcel_count,
                    number_format((float) $bag->total_weight_kg, 3, '.', ''),
                    ucfirst($bag->status),
                ];
            }

            return [
                'columns' => ['Bag #', 'Seal #', 'Origin', 'Destination', 'Parcels', 'Weight (KG)', 'Status'],
                'rows' => $rows,
                'totals' => ['Bags' => count($rows)],
            ];
        }

        // barcode_scan_audit
        $scanQ = ParcelScan::query()
            ->with(['parcel:id,tracking_number', 'branch:id,name', 'hub:id,name', 'scanner:id,name'])
            ->whereBetween('scanned_at', [$filters['start'], $filters['end']]);
        $this->applyScope($scanQ, $user, $filters, 'company_id', 'branch_id');

        $rows = [];
        foreach ($scanQ->latest('scanned_at')->limit(500)->get() as $scan) {
            $rows[] = [
                $scan->parcel?->tracking_number ?? $scan->barcode_value,
                $scan->scan_type,
                $scan->scan_method,
                $scan->hub?->name ?? $scan->branch?->name ?? '-',
                $scan->scanner?->name ?? '-',
                Carbon::parse($scan->scanned_at)->format('Y-m-d H:i'),
            ];
        }

        return [
            'columns' => ['Tracking #', 'Scan Action', 'Method', 'Facility', 'Scanned By', 'Scanned At'],
            'rows' => $rows,
            'totals' => ['Scans Logged' => count($rows)],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function deliveryReturnReports(string $key, User $user, array $filters): array
    {
        if ($key === 'delivery_agent_performance') {
            $assignments = DeliveryAssignment::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['branch_id'], fn ($q, $b) => $q->where('branch_id', $b))
                ->whereDate('scheduled_date', '>=', $filters['from_date'])
                ->whereDate('scheduled_date', '<=', $filters['to_date'])
                ->with('agent:id,name')
                ->get()
                ->groupBy('delivery_agent_id');

            $rows = [];
            $commTotal = '0.00';
            foreach ($assignments as $items) {
                $agentName = $items->first()?->agent?->name ?? 'Unknown Agent';
                $total = $items->count();
                $delivered = $items->where('status', 'delivered')->count();
                $failed = $items->where('status', 'failed')->count();
                $rate = $total > 0 ? number_format(($delivered / $total) * 100, 1).'%' : '0.0%';
                $comm = Money::normalize($items->sum('delivery_commission'));
                $commTotal = Money::add($commTotal, $comm);
                $rows[] = [$agentName, $total, $delivered, $failed, $rate, $comm];
            }

            return [
                'columns' => ['Delivery Agent', 'Assignments', 'Delivered', 'Failed', 'Success Rate', 'Commission Total'],
                'rows' => $rows,
                'totals' => ['Agents' => count($rows), 'Total Commissions' => $commTotal],
            ];
        }

        if ($key === 'failed_delivery_reasons') {
            $attempts = DeliveryAttempt::query()
                ->where('outcome', 'failed')
                ->whereBetween('attempted_at', [$filters['start'], $filters['end']])
                ->whereHas('parcel', fn ($pq) => $pq->accessibleBy($user)->when($filters['branch_id'], fn ($bQ, $b) => $bQ->where('destination_branch_id', $b)))
                ->get()
                ->groupBy('failed_reason');

            $rows = [];
            $totalAttempts = 0;
            foreach ($attempts as $reason => $items) {
                $totalAttempts += $items->count();
                $latest = $items->max('attempted_at');
                $rows[] = [$reason ?: 'Unspecified', $items->count(), $latest ? Carbon::parse($latest)->format('Y-m-d H:i') : '-'];
            }

            return [
                'columns' => ['Failure Reason', 'Failed Attempts', 'Most Recent'],
                'rows' => $rows,
                'totals' => ['Total Failed Attempts' => $totalAttempts],
            ];
        }

        if ($key === 'pod_verification_audit') {
            $pods = ProofOfDelivery::query()
                ->with(['parcel:id,tracking_number', 'agent:id,name'])
                ->whereBetween('delivered_at', [$filters['start'], $filters['end']])
                ->whereHas('parcel', fn ($pq) => $pq->accessibleBy($user)->when($filters['branch_id'], fn ($bQ, $b) => $bQ->where('destination_branch_id', $b)))
                ->latest('id')
                ->limit(400)
                ->get();

            $rows = [];
            foreach ($pods as $pod) {
                $rows[] = [
                    $pod->parcel?->tracking_number ?? '-',
                    $pod->agent?->name ?? '-',
                    $pod->receiver_name,
                    $pod->otp_verified ? 'Yes' : 'No',
                    ($pod->signature_path || $pod->signature_data) ? 'Yes' : 'No',
                    $pod->photo_path ? 'Yes' : 'No',
                    ($pod->latitude && $pod->longitude) ? 'Yes' : 'No',
                    Carbon::parse($pod->delivered_at)->format('Y-m-d H:i'),
                ];
            }

            return [
                'columns' => ['Tracking #', 'Delivery Agent', 'Receiver', 'OTP Verified', 'Signature', 'Photo', 'GPS Captured', 'Delivered At'],
                'rows' => $rows,
                'totals' => ['POD Records' => count($rows)],
            ];
        }

        // return_exchange_register
        $returns = ReturnRequest::query()
            ->accessibleBy($user)
            ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
            ->when($filters['merchant_id'], fn ($q, $m) => $q->where('merchant_id', $m))
            ->whereBetween('created_at', [$filters['start'], $filters['end']])
            ->with(['parcel:id,tracking_number', 'merchant:id,business_name'])
            ->latest('id')
            ->limit(250)
            ->get();

        $exchanges = ExchangeOrder::query()
            ->accessibleBy($user)
            ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
            ->when($filters['merchant_id'], fn ($q, $m) => $q->where('merchant_id', $m))
            ->whereBetween('created_at', [$filters['start'], $filters['end']])
            ->with(['originalParcel:id,tracking_number', 'merchant:id,business_name'])
            ->latest('id')
            ->limit(250)
            ->get();

        $rows = [];
        $chargeSum = '0.00';
        foreach ($returns as $r) {
            $ch = Money::normalize($r->return_charge);
            $chargeSum = Money::add($chargeSum, $ch);
            $rows[] = [$r->return_number, 'Return', $r->parcel?->tracking_number ?? '-', $r->merchant?->business_name ?? '-', $ch, $r->status, $r->created_at?->format('Y-m-d')];
        }
        foreach ($exchanges as $ex) {
            $ch = Money::normalize($ex->exchange_charge);
            $chargeSum = Money::add($chargeSum, $ch);
            $rows[] = [$ex->exchange_number, 'Exchange', $ex->originalParcel?->tracking_number ?? '-', $ex->merchant?->business_name ?? '-', $ch, $ex->status, $ex->created_at?->format('Y-m-d')];
        }

        return [
            'columns' => ['Reference #', 'Flow', 'Original Tracking #', 'Merchant', 'Service Fee', 'Status', 'Created'],
            'rows' => $rows,
            'totals' => ['Reverse Records' => count($rows), 'Total Service Fees' => $chargeSum],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function financeReports(string $key, User $user, array $filters): array
    {
        if ($key === 'cod_collection_register') {
            $items = CodCollection::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['branch_id'], fn ($q, $b) => $q->where('branch_id', $b))
                ->when($filters['merchant_id'], fn ($q, $m) => $q->where('merchant_id', $m))
                ->whereBetween('collected_at', [$filters['start'], $filters['end']])
                ->with(['parcel:id,tracking_number', 'merchant:id,business_name'])
                ->latest('id')
                ->limit(500)
                ->get();

            $rows = [];
            $collectedSum = '0.00';
            foreach ($items as $c) {
                $col = Money::normalize($c->collected_amount);
                $collectedSum = Money::add($collectedSum, $col);
                $rows[] = [
                    $c->collection_number,
                    $c->parcel?->tracking_number ?? '-',
                    $c->merchant?->business_name ?? '-',
                    Money::normalize($c->expected_amount),
                    $col,
                    Money::normalize($c->adjusted_amount),
                    $c->reconciliation_status,
                    Carbon::parse($c->collected_at)->format('Y-m-d H:i'),
                ];
            }

            return [
                'columns' => ['Collection #', 'Tracking #', 'Merchant', 'Expected COD', 'Collected', 'Adjustment', 'Recon Status', 'Collected At'],
                'rows' => $rows,
                'totals' => ['Collections' => count($rows), 'Total Collected' => $collectedSum],
            ];
        }

        if ($key === 'rider_cash_in_hand') {
            $deposits = BranchCashDeposit::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['branch_id'], fn ($q, $b) => $q->where('branch_id', $b))
                ->whereBetween('submitted_at', [$filters['start'], $filters['end']])
                ->with(['agent:id,name', 'branch:id,name'])
                ->latest('id')
                ->limit(400)
                ->get();

            $rows = [];
            $verifiedSum = '0.00';
            foreach ($deposits as $d) {
                $ver = Money::normalize($d->verified_amount ?? '0.00');
                $verifiedSum = Money::add($verifiedSum, $ver);
                $rows[] = [
                    $d->deposit_number,
                    $d->agent?->name ?? '-',
                    $d->branch?->name ?? '-',
                    Money::normalize($d->declared_amount),
                    $ver,
                    Money::normalize($d->discrepancy_amount),
                    $d->status,
                    Carbon::parse($d->submitted_at)->format('Y-m-d H:i'),
                ];
            }

            return [
                'columns' => ['Deposit #', 'Delivery Agent', 'Branch', 'Declared', 'Verified', 'Discrepancy', 'Status', 'Submitted At'],
                'rows' => $rows,
                'totals' => ['Deposits' => count($rows), 'Total Verified' => $verifiedSum],
            ];
        }

        if ($key === 'merchant_wallet_balances') {
            $walletQ = MerchantWallet::query()->with('merchant:id,business_name,merchant_code');
            $this->applyScope($walletQ, $user, $filters, 'company_id', null, 'merchant_id');

            $rows = [];
            $availTotal = '0.00';
            foreach ($walletQ->get() as $w) {
                $avail = Money::normalize($w->available_balance);
                $availTotal = Money::add($availTotal, $avail);
                $rows[] = [
                    $w->merchant?->business_name ?? '-',
                    $w->merchant?->merchant_code ?? '-',
                    Money::normalize($w->total_cod_credited),
                    Money::normalize($w->total_charges_debited),
                    Money::normalize($w->total_settled),
                    Money::normalize($w->pending_settlement_balance),
                    $avail,
                ];
            }

            return [
                'columns' => ['Merchant', 'Code', 'Total COD Credited', 'Charges Debited', 'Total Settled', 'Pending Settlement', 'Available Balance'],
                'rows' => $rows,
                'totals' => ['Wallets' => count($rows), 'Total Available Payable' => $availTotal],
            ];
        }

        if ($key === 'merchant_settlement_register') {
            $settlements = MerchantSettlement::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['merchant_id'], fn ($q, $m) => $q->where('merchant_id', $m))
                ->whereBetween('created_at', [$filters['start'], $filters['end']])
                ->with('merchant:id,business_name')
                ->latest('id')
                ->limit(400)
                ->get();

            $rows = [];
            $paidTotal = '0.00';
            foreach ($settlements as $s) {
                $paid = Money::normalize($s->paid_amount);
                $paidTotal = Money::add($paidTotal, $paid);
                $deductions = Money::add(Money::add($s->delivery_charges, $s->cod_charges), $s->other_charges);
                $rows[] = [
                    $s->settlement_number,
                    $s->merchant?->business_name ?? '-',
                    ucfirst($s->cycle),
                    Money::normalize($s->total_cod),
                    $deductions,
                    Money::normalize($s->net_payable),
                    $paid,
                    Money::normalize($s->remaining_amount),
                    $s->status,
                ];
            }

            return [
                'columns' => ['Settlement #', 'Merchant', 'Cycle', 'Gross COD', 'Charges Deducted', 'Net Payable', 'Paid Amount', 'Remaining', 'Status'],
                'rows' => $rows,
                'totals' => ['Settlements' => count($rows), 'Total Paid Out' => $paidTotal],
            ];
        }

        if ($key === 'delivery_revenue_summary') {
            $parcels = Parcel::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['branch_id'], fn ($q, $b) => $q->where('origin_branch_id', $b))
                ->whereBetween('created_at', [$filters['start'], $filters['end']])
                ->whereHas('charge')
                ->with('charge')
                ->get();

            $grouped = $parcels->groupBy(fn ($p) => $p->charge->pricing_zone);
            $rows = [];
            $revTotal = '0.00';
            foreach ($grouped as $zone => $items) {
                $zoneRev = Money::normalize($items->sum(fn ($p) => (float) $p->charge->total_charge));
                $revTotal = Money::add($revTotal, $zoneRev);
                $rows[] = [
                    ucwords(str_replace('_', ' ', (string) $zone)),
                    $items->count(),
                    Money::normalize($items->sum(fn ($p) => (float) $p->charge->delivery_charge)),
                    Money::normalize($items->sum(fn ($p) => (float) $p->charge->extra_weight_charge)),
                    Money::normalize($items->sum(fn ($p) => (float) $p->charge->cod_charge)),
                    Money::normalize($items->sum(fn ($p) => (float) $p->charge->discount_amount)),
                    $zoneRev,
                ];
            }

            return [
                'columns' => ['Pricing Zone', 'Parcels', 'Delivery Base', 'Weight Add-On', 'COD Fee', 'Promo Discounts', 'Net Revenue'],
                'rows' => $rows,
                'totals' => ['Net Fee Revenue' => $revTotal],
            ];
        }

        // expense_voucher_register
        $expQ = Expense::query()
            ->with('branch:id,name')
            ->whereDate('expense_date', '>=', $filters['from_date'])
            ->whereDate('expense_date', '<=', $filters['to_date'])
            ->latest('expense_date');
        $this->applyScope($expQ, $user, $filters, 'company_id', 'branch_id');

        $rows = [];
        $expSum = '0.00';
        foreach ($expQ->limit(400)->get() as $e) {
            $amt = Money::normalize($e->amount);
            $expSum = Money::add($expSum, $amt);
            $rows[] = [
                $e->expense_number,
                ucfirst(str_replace('_', ' ', $e->category)),
                $e->branch?->name ?? 'Central',
                $e->description,
                $amt,
                Carbon::parse($e->expense_date)->toDateString(),
                $e->approval_status,
            ];
        }

        return [
            'columns' => ['Expense #', 'Category', 'Branch', 'Description', 'Amount', 'Date', 'Approval'],
            'rows' => $rows,
            'totals' => ['Vouchers' => count($rows), 'Total Expense' => $expSum],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function crmSupportReports(string $key, User $user, array $filters): array
    {
        if ($key === 'merchant_performance_ranking') {
            $parcels = Parcel::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['branch_id'], fn ($q, $b) => $q->where('origin_branch_id', $b))
                ->whereNotNull('merchant_id')
                ->whereBetween('created_at', [$filters['start'], $filters['end']])
                ->with(['merchant:id,business_name,merchant_code', 'charge'])
                ->get()
                ->groupBy('merchant_id');

            $rows = [];
            foreach ($parcels as $items) {
                $m = $items->first()?->merchant;
                $rows[] = [
                    $m?->business_name ?? 'Merchant',
                    $m?->merchant_code ?? '-',
                    $items->count(),
                    $items->whereIn('current_status', ['Delivered', 'Partial Delivered'])->count(),
                    Money::normalize($items->sum('cod_amount')),
                    Money::normalize($items->sum(fn ($p) => (float) ($p->charge?->total_charge ?? 0))),
                ];
            }
            usort($rows, fn ($a, $b) => $b[2] <=> $a[2]);

            return [
                'columns' => ['Merchant Name', 'Code', 'Parcels', 'Delivered', 'COD Volume', 'Service Fees'],
                'rows' => $rows,
                'totals' => ['Active Merchants' => count($rows)],
            ];
        }

        if ($key === 'customer_feedback_ratings') {
            $feedbacks = CustomerFeedback::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->whereBetween('created_at', [$filters['start'], $filters['end']])
                ->with(['customer:id,name', 'parcel:id,tracking_number'])
                ->latest('id')
                ->limit(300)
                ->get();

            $rows = [];
            foreach ($feedbacks as $f) {
                $rows[] = [
                    ucfirst($f->feedback_type),
                    $f->parcel?->tracking_number ?? '-',
                    $f->customer?->name ?? '-',
                    $f->rating ? $f->rating.'/5' : '-',
                    $f->subject,
                    ucfirst($f->status),
                    $f->created_at?->format('Y-m-d'),
                ];
            }

            return [
                'columns' => ['Type', 'Tracking #', 'Customer', 'Rating', 'Subject', 'Status', 'Submitted'],
                'rows' => $rows,
                'totals' => ['Feedback Count' => count($rows)],
            ];
        }

        if ($key === 'support_ticket_sla') {
            $tickets = SupportTicket::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['merchant_id'], fn ($q, $m) => $q->where('merchant_id', $m))
                ->whereBetween('created_at', [$filters['start'], $filters['end']])
                ->with(['merchant:id,business_name', 'assignee:id,name'])
                ->latest('id')
                ->limit(400)
                ->get();

            $rows = [];
            $breachedCount = 0;
            foreach ($tickets as $t) {
                $breached = ! in_array($t->status, ['resolved', 'closed'], true) && $t->sla_due_at?->isPast();
                if ($breached) {
                    $breachedCount++;
                }
                $rows[] = [
                    $t->ticket_number,
                    SupportTicket::CATEGORIES[$t->category] ?? $t->category,
                    ucfirst($t->priority),
                    $t->merchant?->business_name ?? 'Customer',
                    $t->assignee?->name ?? 'Unassigned',
                    SupportTicket::STATUSES[$t->status] ?? $t->status,
                    $t->sla_due_at?->format('Y-m-d H:i') ?? '-',
                    $breached ? 'Breached' : 'Within SLA',
                ];
            }

            return [
                'columns' => ['Ticket #', 'Category', 'Priority', 'Merchant', 'Assignee', 'Status', 'SLA Target', 'SLA Health'],
                'rows' => $rows,
                'totals' => ['Tickets' => count($rows), 'SLA Breached' => $breachedCount],
            ];
        }

        // api_webhook_delivery_health
        $delQ = WebhookDelivery::query()
            ->with(['endpoint:id,name,url'])
            ->whereBetween('created_at', [$filters['start'], $filters['end']])
            ->latest('id');
        $this->applyScope($delQ, $user, $filters, 'company_id', null, 'merchant_id');

        $rows = [];
        foreach ($delQ->limit(400)->get() as $d) {
            $rows[] = [
                $d->event_id,
                $d->event_name,
                $d->endpoint?->name ?? 'Removed Endpoint',
                $d->attempt_count.'/'.$d->max_attempts,
                $d->http_status ?? '-',
                ucfirst($d->status),
                $d->delivered_at?->format('Y-m-d H:i') ?? '-',
            ];
        }

        return [
            'columns' => ['Event ID', 'Event', 'Webhook Endpoint', 'Attempts', 'HTTP Code', 'Status', 'Delivered At'],
            'rows' => $rows,
            'totals' => ['Deliveries Logged' => count($rows)],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function hrFleetReports(string $key, User $user, array $filters): array
    {
        if ($key === 'employee_attendance_register') {
            $attQ = Attendance::query()
                ->with(['employee:id,employee_code,full_name', 'branch:id,name'])
                ->whereDate('attendance_date', '>=', $filters['from_date'])
                ->whereDate('attendance_date', '<=', $filters['to_date']);
            $this->applyScope($attQ, $user, $filters, 'company_id', 'branch_id');

            $grouped = $attQ->get()->groupBy('employee_id');
            $rows = [];
            foreach ($grouped as $items) {
                $emp = $items->first()?->employee;
                $rows[] = [
                    $emp?->employee_code ?? '-',
                    $emp?->full_name ?? '-',
                    $items->first()?->branch?->name ?? '-',
                    $items->where('status', 'present')->count(),
                    $items->where('status', 'late')->count(),
                    $items->count(),
                    number_format((float) $items->sum('worked_hours'), 2, '.', ''),
                ];
            }

            return [
                'columns' => ['Code', 'Employee Name', 'Branch', 'Present Days', 'Late Days', 'Records', 'Total Worked Hours'],
                'rows' => $rows,
                'totals' => ['Employees' => count($rows)],
            ];
        }

        if ($key === 'monthly_payroll_summary') {
            $payrolls = Payroll::query()
                ->accessibleBy($user)
                ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
                ->when($filters['branch_id'], fn ($q, $b) => $q->where('branch_id', $b))
                ->with('employee:id,employee_code,full_name')
                ->latest('id')
                ->limit(400)
                ->get();

            $rows = [];
            $netSum = '0.00';
            foreach ($payrolls as $p) {
                $net = Money::normalize($p->net_salary);
                $netSum = Money::add($netSum, $net);
                $rows[] = [
                    $p->payroll_number,
                    $p->employee?->full_name ?? '-',
                    $p->payroll_month,
                    Money::normalize(Money::add($p->basic_salary, $p->allowances)),
                    Money::normalize(Money::add(Money::add($p->delivery_commission, $p->pickup_commission), $p->bonus)),
                    Money::normalize($p->advance_deduction),
                    $net,
                    ucfirst($p->status),
                ];
            }

            return [
                'columns' => ['Payroll #', 'Employee', 'Month', 'Basic + Allow', 'Commissions + Bonus', 'Advance Recovery', 'Net Salary', 'Status'],
                'rows' => $rows,
                'totals' => ['Payslips' => count($rows), 'Total Net Payroll' => $netSum],
            ];
        }

        // fleet_trip_fuel_cost
        $vehQ = Vehicle::query()->accessibleBy($user)->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c));
        $vehicles = $vehQ->get();

        $tripsByVehicle = VehicleTrip::query()
            ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
            ->whereDate('trip_date', '>=', $filters['from_date'])
            ->whereDate('trip_date', '<=', $filters['to_date'])
            ->get()
            ->groupBy('vehicle_id');

        $fuelByVehicle = VehicleFuelLog::query()
            ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
            ->whereDate('fuel_date', '>=', $filters['from_date'])
            ->whereDate('fuel_date', '<=', $filters['to_date'])
            ->get()
            ->groupBy('vehicle_id');

        $maintByVehicle = VehicleMaintenance::query()
            ->when($filters['company_id'], fn ($q, $c) => $q->where('company_id', $c))
            ->whereDate('service_date', '>=', $filters['from_date'])
            ->whereDate('service_date', '<=', $filters['to_date'])
            ->get()
            ->groupBy('vehicle_id');

        $rows = [];
        $fleetTotalCost = '0.00';
        foreach ($vehicles as $v) {
            $trips = $tripsByVehicle->get($v->id, collect());
            $fuels = $fuelByVehicle->get($v->id, collect());
            $maints = $maintByVehicle->get($v->id, collect());

            $fuelCost = Money::normalize($fuels->sum('total_cost'));
            $maintCost = Money::normalize($maints->sum('cost'));
            $fleetTotalCost = Money::add($fleetTotalCost, Money::add($fuelCost, $maintCost));

            $rows[] = [
                $v->registration_number,
                Vehicle::TYPES[$v->vehicle_type] ?? $v->vehicle_type,
                $trips->count(),
                (int) $trips->sum('distance_km').' km',
                number_format((float) $fuels->sum('liters'), 2, '.', ''),
                $fuelCost,
                $maintCost,
            ];
        }

        return [
            'columns' => ['Registration #', 'Vehicle Type', 'Trips', 'Total Distance', 'Fuel Liters', 'Fuel Cost', 'Maintenance Cost'],
            'rows' => $rows,
            'totals' => ['Vehicles' => count($rows), 'Total Fuel + Maint' => $fleetTotalCost],
        ];
    }

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyScope(Builder $query, User $user, array $filters, ?string $companyCol, ?string $branchCol = null, ?string $merchantCol = null): void
    {
        if ($companyCol !== null) {
            if (! $user->isSuperAdmin()) {
                $query->where($companyCol, $user->company_id ?? -1);
            } elseif ($filters['company_id']) {
                $query->where($companyCol, $filters['company_id']);
            }
        }

        if ($branchCol !== null) {
            if ($filters['branch_id']) {
                $query->where($branchCol, $filters['branch_id']);
            } elseif (! $user->isSuperAdmin() && ! $user->hasCompanyWideScope() && ! $user->hasAnyRole(['Merchant', 'Customer'])) {
                $query->whereIn($branchCol, $filters['branch_ids'] ?: [-1]);
            }
        }

        if ($merchantCol !== null) {
            if ($user->hasRole('Merchant')) {
                $query->where($merchantCol, $user->merchant?->id ?? -1);
            } elseif ($filters['merchant_id']) {
                $query->where($merchantCol, $filters['merchant_id']);
            }
        }
    }
}
