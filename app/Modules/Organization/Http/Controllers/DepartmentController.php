<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Organization\Http\Requests\StoreDepartmentRequest;
use App\Modules\Organization\Http\Requests\UpdateDepartmentRequest;
use App\Modules\Organization\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Department::class);
        $user = $request->user();

        $departments = Department::query()
            ->with(['company:id,name', 'branch:id,name'])
            ->withCount('users')
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->when(! $user->isSuperAdmin() && ! $user->hasCompanyWideScope(), function ($q) use ($user) {
                $ids = $user->accessibleBranchIds();
                $q->where(fn ($sub) => $sub->whereNull('branch_id')->orWhereIn('branch_id', $ids === [] ? [-1] : $ids));
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('modules.organization.departments.index', compact('departments'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Department::class);
        $user = $request->user();

        return view('modules.organization.departments.create', [
            'companies' => $this->scopeService->accessibleCompanies($user),
            'branches' => $this->scopeService->accessibleBranches($user),
        ]);
    }

    public function store(StoreDepartmentRequest $request): RedirectResponse
    {
        $this->authorize('create', Department::class);
        $user = $request->user();
        $data = $request->validated();

        if (! $user->canAccessCompany((int) $data['company_id'])) {
            abort(403);
        }

        $department = Department::create($data);

        return redirect()->route('departments.index')
            ->with('success', "Department {$department->name} created successfully.");
    }

    public function edit(Request $request, Department $department): View
    {
        $this->authorize('update', $department);
        $user = $request->user();

        return view('modules.organization.departments.edit', [
            'department' => $department,
            'companies' => $this->scopeService->accessibleCompanies($user),
            'branches' => $this->scopeService->accessibleBranches($user, $department->company_id),
        ]);
    }

    public function update(UpdateDepartmentRequest $request, Department $department): RedirectResponse
    {
        $this->authorize('update', $department);
        $data = $request->validated();

        if (! $request->user()->canAccessCompany((int) $data['company_id'])) {
            abort(403);
        }

        $department->update($data);

        return redirect()->route('departments.index')
            ->with('success', "Department {$department->name} updated successfully.");
    }

    public function destroy(Department $department): RedirectResponse
    {
        $this->authorize('delete', $department);
        $department->delete();

        return redirect()->route('departments.index')
            ->with('success', 'Department archived successfully.');
    }
}
