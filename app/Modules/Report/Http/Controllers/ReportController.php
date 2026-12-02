<?php

namespace App\Modules\Report\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Report\Services\ReportingService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportingService $reporting,
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if (! $user->can('reports.view')) {
            abort(403);
        }

        $groupedCatalog = $this->reporting->availableCatalogGrouped($user);

        return view('modules.report.index', compact('groupedCatalog'));
    }

    public function show(Request $request, string $reportKey): View
    {
        $user = $request->user();
        $result = $this->reporting->generate($user, $reportKey, $request->all());

        $branches = $this->scopeService->accessibleBranches($user, $result['filters']['company_id']);
        $merchants = $user->hasRole('Merchant')
            ? collect([$user->merchant])->filter()
            : Merchant::query()->accessibleBy($user)->orderBy('business_name')->get(['id', 'business_name', 'merchant_code']);

        return view('modules.report.show', [
            'report' => $result['report'],
            'filters' => $result['filters'],
            'branches' => $branches,
            'merchants' => $merchants,
        ]);
    }

    public function exportCsv(Request $request, string $reportKey): StreamedResponse
    {
        $user = $request->user();
        if (! $user->can('reports.export')) {
            abort(403, 'You do not have permission to export reports.');
        }

        $result = $this->reporting->generate($user, $reportKey, $request->all());
        $report = $result['report'];
        $filename = $reportKey.'_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, array_map($this->sanitizeCsvCell(...), $report['columns']));
            foreach ($report['rows'] as $row) {
                fputcsv($handle, array_map($this->sanitizeCsvCell(...), $row));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function printView(Request $request, string $reportKey): View
    {
        $user = $request->user();
        if (! $user->can('reports.print')) {
            abort(403, 'You do not have permission to print reports.');
        }

        $result = $this->reporting->generate($user, $reportKey, $request->all());

        return view('modules.report.print', [
            'report' => $result['report'],
            'filters' => $result['filters'],
        ]);
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'".$str;
        }

        return $str;
    }
}
