<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContextSwitchController extends Controller
{
    public function switch(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($request->filled('company_id')) {
            $companyId = (int) $request->input('company_id');
            if (! $user->canAccessCompany($companyId) || ! Company::query()->whereKey($companyId)->exists()) {
                abort(403, 'Unauthorized company context switch.');
            }
            $request->session()->put('active_company_id', $companyId);
            $firstBranch = Branch::query()->where('company_id', $companyId)->accessibleBy($user)->value('id');
            if ($firstBranch) {
                $request->session()->put('active_branch_id', $firstBranch);
            } else {
                $request->session()->forget('active_branch_id');
            }
        }

        if ($request->filled('branch_id')) {
            $branchId = (int) $request->input('branch_id');
            if (! $user->canAccessBranch($branchId)) {
                abort(403, 'Unauthorized branch context switch.');
            }
            $branch = Branch::query()->findOrFail($branchId);
            $request->session()->put('active_branch_id', $branch->id);
            $request->session()->put('active_company_id', $branch->company_id);

            AuditLogger::log('branch_switched', 'branches', $branch, null, ['branch_id' => $branch->id], "Switched active branch to {$branch->name}");
        }

        return back()->with('success', 'Workspace context updated.');
    }
}
