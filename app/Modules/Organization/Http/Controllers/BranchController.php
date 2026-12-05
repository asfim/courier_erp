<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Organization\Http\Requests\StoreBranchRequest;
use App\Modules\Organization\Http\Requests\UpdateBranchRequest;
use App\Modules\Organization\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Branch::class);
        $user = $request->user();

        $branches = Branch::query()
            ->accessibleBy($user)
            ->with(['company:id,name,code', 'manager:id,name'])
            ->withCount(['primaryUsers', 'users'])
            ->when($request->filled('company_id') && $user->canAccessCompany((int) $request->input('company_id')), fn ($q) => $q->where('company_id', (int) $request->input('company_id')))
            ->when($request->filled('branch_type'), fn ($q) => $q->where('branch_type', $request->string('branch_type')->toString()))
            ->when($request->filled('operating_status'), fn ($q) => $q->where('operating_status', $request->string('operating_status')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('district', 'like', $term)->orWhere('area', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $companies = $this->scopeService->accessibleCompanies($user);

        return view('modules.organization.branches.index', compact('branches', 'companies'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Branch::class);
        $user = $request->user();
        $companies = $this->scopeService->accessibleCompanies($user);
        $managers = User::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id))
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('modules.organization.branches.create', compact('companies', 'managers'));
    }

    public function store(StoreBranchRequest $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Branch::class);
        $user = $request->user();
        $data = $request->validated();

        if (! $user->canAccessCompany((int) $data['company_id'])) {
            abort(403, 'Unauthorized company selection.');
        }

        $data['is_head_office'] = $request->boolean('is_head_office');
        $branch = Branch::create($data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Branch {$branch->name} created successfully.",
                'branch' => [
                    'id' => $branch->id,
                    'company_id' => $branch->company_id,
                    'name' => $branch->name,
                    'code' => $branch->code,
                    'branch_type' => $branch->branch_type,
                    'operating_status' => $branch->operating_status,
                ],
            ], 201);
        }

        return $this->safeRedirect($request, route('branches.show', $branch))
            ->with('success', "Branch {$branch->name} created successfully.");
    }

    public function show(Request $request, Branch $branch): View|JsonResponse
    {
        $this->authorize('view', $branch);

        if ($request->expectsJson()) {
            return response()->json([
                'branch' => [
                    'id' => $branch->id,
                    'company_id' => $branch->company_id,
                    'name' => $branch->name,
                    'code' => $branch->code,
                    'branch_type' => $branch->branch_type,
                    'operating_status' => $branch->operating_status,
                    'phone' => $branch->phone,
                    'alternative_phone' => $branch->alternative_phone,
                    'email' => $branch->email,
                    'division' => $branch->division,
                    'district' => $branch->district,
                    'upazila' => $branch->upazila,
                    'area' => $branch->area,
                    'address' => $branch->address,
                    'is_head_office' => (bool) $branch->is_head_office,
                ],
            ]);
        }

        $branch->load(['company', 'manager', 'departments']);

        $assignedUsers = $branch->users()->with('roles')->orderBy('name')->get();
        $primaryStaff = $branch->primaryUsers()->with('roles')->orderBy('name')->get();
        $candidateUsers = User::query()
            ->where('company_id', $branch->company_id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('modules.organization.branches.show', compact('branch', 'assignedUsers', 'primaryStaff', 'candidateUsers'));
    }

    public function edit(Request $request, Branch $branch): View
    {
        $this->authorize('update', $branch);
        $user = $request->user();
        $companies = $this->scopeService->accessibleCompanies($user);
        $managers = User::query()
            ->where('company_id', $branch->company_id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('modules.organization.branches.edit', compact('branch', 'companies', 'managers'));
    }

    public function update(UpdateBranchRequest $request, Branch $branch): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $branch);
        $user = $request->user();
        $data = $request->validated();

        if (! $user->canAccessCompany((int) $data['company_id'])) {
            abort(403, 'Unauthorized company selection.');
        }

        $data['is_head_office'] = $request->boolean('is_head_office');
        $branch->update($data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Branch {$branch->name} updated successfully.",
                'branch' => [
                    'id' => $branch->id,
                    'company_id' => $branch->company_id,
                    'name' => $branch->name,
                    'code' => $branch->code,
                    'branch_type' => $branch->branch_type,
                    'operating_status' => $branch->operating_status,
                ],
            ]);
        }

        return $this->safeRedirect($request, route('branches.show', $branch))
            ->with('success', "Branch {$branch->name} updated successfully.");
    }

    public function assignUsers(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorize('assignStaff', $branch);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'is_primary' => ['nullable', 'boolean'],
            'can_access_financials' => ['nullable', 'boolean'],
        ]);

        $targetUser = User::query()->findOrFail($validated['user_id']);
        if ((int) $targetUser->company_id !== (int) $branch->company_id) {
            return back()->withErrors(['user_id' => 'User must belong to the same company as this branch.']);
        }

        DB::transaction(function () use ($branch, $targetUser, $request): void {
            $isPrimary = $request->boolean('is_primary');
            $canFinancials = $request->boolean('can_access_financials');

            $branch->users()->syncWithoutDetaching([
                $targetUser->id => [
                    'is_primary' => $isPrimary,
                    'can_access_financials' => $canFinancials,
                    'assigned_by' => $request->user()->id,
                ],
            ]);

            if ($isPrimary) {
                $targetUser->update(['primary_branch_id' => $branch->id]);
            }

            AuditLogger::log(
                'branch_staff_assigned',
                'branches',
                $branch,
                null,
                ['user_id' => $targetUser->id, 'is_primary' => $isPrimary, 'can_access_financials' => $canFinancials],
                "Assigned {$targetUser->name} to branch {$branch->name}",
            );
        });

        return back()->with('success', 'Staff assigned to branch successfully.');
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $branch);
        $branch->delete();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Branch archived successfully.']);
        }

        return $this->safeRedirect($request, route('branches.index'))
            ->with('success', 'Branch archived successfully.');
    }
}
