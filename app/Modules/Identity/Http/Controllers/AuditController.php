<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\AuditLog;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Services\AccessScopeService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function auditLogs(Request $request): View
    {
        $this->authorize('audit_logs.view');
        $user = $request->user();

        $logs = AuditLog::query()
            ->with(['user:id,name,email', 'company:id,name', 'branch:id,name'])
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->when(! $user->isSuperAdmin() && ! $user->hasCompanyWideScope(), fn ($q) => $q->whereIn('branch_id', $user->accessibleBranchIds() ?: [-1]))
            ->when($request->filled('event'), fn ($q) => $q->where('event', $request->string('event')->toString()))
            ->when($request->filled('module'), fn ($q) => $q->where('module', $request->string('module')->toString()))
            ->when($request->filled('from_date'), fn ($q) => $q->whereDate('created_at', '>=', $request->string('from_date')->toString()))
            ->when($request->filled('to_date'), fn ($q) => $q->whereDate('created_at', '<=', $request->string('to_date')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('description', 'like', $term)->orWhere('ip_address', 'like', $term)->orWhere('auditable_type', 'like', $term));
            })
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        $events = AuditLog::query()->distinct()->orderBy('event')->pluck('event');
        $modules = AuditLog::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module');

        return view('modules.identity.audits.index', compact('logs', 'events', 'modules'));
    }

    public function loginHistories(Request $request): View
    {
        $this->authorize('audit_logs.view');
        $user = $request->user();

        $histories = LoginHistory::query()
            ->with('user:id,name,company_id,primary_branch_id')
            ->when(! $user->isSuperAdmin(), function ($q) use ($user) {
                $q->whereHas('user', fn ($u) => $u->where('company_id', $user->company_id ?? -1));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('email', 'like', $term)->orWhere('ip_address', 'like', $term));
            })
            ->latest('logged_in_at')
            ->paginate(20)
            ->withQueryString();

        return view('modules.identity.audits.login-histories', compact('histories'));
    }
}
