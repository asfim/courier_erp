<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Requests\StoreUserRequest;
use App\Modules\Identity\Http\Requests\UpdateUserRequest;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\UserInvitation;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Organization\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);
        $actor = $request->user();

        $users = User::query()
            ->with(['company:id,name,code', 'primaryBranch:id,name,code', 'roles:id,name,display_name'])
            ->when(! $actor->isSuperAdmin(), fn ($q) => $q->where('company_id', $actor->company_id ?? -1))
            ->when(! $actor->isSuperAdmin() && ! $actor->hasCompanyWideScope(), function ($q) use ($actor) {
                $ids = $actor->accessibleBranchIds();
                $q->whereIn('primary_branch_id', $ids === [] ? [-1] : $ids);
            })
            ->when($request->filled('role'), fn ($q) => $q->role($request->string('role')->toString()))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('branch_id') && $actor->canAccessBranch((int) $request->input('branch_id')), fn ($q) => $q->where('primary_branch_id', (int) $request->input('branch_id')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('employee_code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $roles = Role::query()->orderBy('name')->get();
        $branches = $this->scopeService->accessibleBranches($actor);

        return view('modules.identity.users.index', compact('users', 'roles', 'branches'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', User::class);
        $actor = $request->user();

        return view('modules.identity.users.create', $this->formOptions($actor));
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);
        $actor = $request->user();
        $data = $request->validated();

        if ($data['role'] === 'Super Admin' && ! $actor->isSuperAdmin()) {
            abort(403, 'Only Super Admin can assign the Super Admin role.');
        }

        $companyId = $actor->isSuperAdmin()
            ? ($data['company_id'] ?? $actor->company_id)
            : $actor->company_id;

        if (! empty($data['primary_branch_id']) && ! $actor->canAccessBranch((int) $data['primary_branch_id'])) {
            abort(403, 'Unauthorized primary branch assignment.');
        }

        $invitationUrl = null;

        $createdUser = DB::transaction(function () use ($data, $actor, $companyId, $request, &$invitationUrl): User {
            $isInvite = $data['onboarding_mode'] === 'invite';

            $user = User::create([
                'company_id' => $companyId,
                'primary_branch_id' => $data['primary_branch_id'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'name' => $data['name'],
                'user_type' => $data['user_type'],
                'email' => strtolower(trim($data['email'])),
                'phone' => $data['phone'] ?? null,
                'employee_code' => $data['employee_code'] ?? null,
                'password' => Hash::make($isInvite ? Str::random(40) : $data['password']),
                'status' => $data['status'],
                'force_password_change' => $isInvite || $request->boolean('force_password_change'),
                'invited_by' => $actor->id,
            ]);

            $user->syncRoles([$data['role']]);

            if ($actor->can('roles.assign') && ! empty($data['permissions'])) {
                $user->syncPermissions($data['permissions']);
            }

            $this->syncBranches($user, $data['primary_branch_id'] ?? null, $data['branch_ids'] ?? [], $actor);

            if ($isInvite) {
                $plainToken = Str::random(48);
                UserInvitation::create([
                    'user_id' => $user->id,
                    'token_hash' => hash('sha256', $plainToken),
                    'invited_by' => $actor->id,
                    'expires_at' => now()->addHours((int) config('erp.security.invitation_expiry_hours', 48)),
                ]);
                $invitationUrl = route('invitation.accept', $plainToken);
            }

            AuditLogger::log('user_onboarded', 'users', $user, null, ['role' => $data['role'], 'mode' => $data['onboarding_mode']], "Created user {$user->email} with role {$data['role']}");

            return $user;
        });

        $redirect = redirect()->route('users.show', $createdUser)
            ->with('success', "User {$createdUser->name} created successfully.");

        if ($invitationUrl) {
            $redirect->with('invitation_url', $invitationUrl);
        }

        return $redirect;
    }

    public function show(User $user): View
    {
        $this->authorize('view', $user);
        $user->load(['company', 'primaryBranch', 'department', 'roles', 'permissions', 'branches', 'loginHistories' => fn ($q) => $q->latest('logged_in_at')->limit(10)]);

        return view('modules.identity.users.show', compact('user'));
    }

    public function edit(Request $request, User $user): View
    {
        $this->authorize('update', $user);
        $actor = $request->user();
        $user->load(['roles', 'permissions', 'branches']);

        return view('modules.identity.users.edit', array_merge(['targetUser' => $user], $this->formOptions($actor)));
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        $actor = $request->user();
        $data = $request->validated();

        if ($data['role'] === 'Super Admin' && ! $actor->isSuperAdmin()) {
            abort(403, 'Only Super Admin can assign the Super Admin role.');
        }

        if (! empty($data['primary_branch_id']) && ! $actor->canAccessBranch((int) $data['primary_branch_id'])) {
            abort(403, 'Unauthorized primary branch selection.');
        }

        DB::transaction(function () use ($user, $data, $actor, $request): void {
            $oldRole = $user->primaryRoleName();

            $payload = [
                'company_id' => $actor->isSuperAdmin() ? ($data['company_id'] ?? $user->company_id) : $user->company_id,
                'primary_branch_id' => $data['primary_branch_id'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'name' => $data['name'],
                'user_type' => $data['user_type'],
                'email' => strtolower(trim($data['email'])),
                'phone' => $data['phone'] ?? null,
                'employee_code' => $data['employee_code'] ?? null,
                'status' => $data['status'],
                'force_password_change' => $request->boolean('force_password_change'),
            ];

            if (! empty($data['password'])) {
                $payload['password'] = Hash::make($data['password']);
            }

            if ($data['status'] === 'active') {
                $payload['failed_login_attempts'] = 0;
                $payload['locked_until'] = null;
            }

            $user->update($payload);
            $user->syncRoles([$data['role']]);

            if ($actor->can('roles.assign')) {
                $user->syncPermissions($data['permissions'] ?? []);
            }

            $this->syncBranches($user, $data['primary_branch_id'] ?? null, $data['branch_ids'] ?? [], $actor);

            if ($oldRole !== $data['role']) {
                AuditLogger::log('role_changed', 'users', $user, ['role' => $oldRole], ['role' => $data['role']], "Role changed from {$oldRole} to {$data['role']}");
            }
        });

        return redirect()->route('users.show', $user)
            ->with('success', "User {$user->name} updated successfully.");
    }

    public function unlock(User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->update([
            'status' => 'active',
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);

        AuditLogger::log('account_unlocked', 'users', $user, null, ['status' => 'active'], "Unlocked account {$user->email}");

        return back()->with('success', "Account {$user->name} unlocked.");
    }

    public function resendInvite(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        $plainToken = Str::random(48);

        UserInvitation::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainToken),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addHours((int) config('erp.security.invitation_expiry_hours', 48)),
        ]);

        AuditLogger::log('invitation_resent', 'users', $user, null, null, "Generated new invitation link for {$user->email}");

        return back()
            ->with('success', 'Fresh secure onboarding invitation link generated.')
            ->with('invitation_url', route('invitation.accept', $plainToken));
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);
        $user->delete();

        return redirect()->route('users.index')
            ->with('success', 'User deactivated and archived.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(User $actor): array
    {
        $rolesQuery = Role::query()->orderBy('name');
        if (! $actor->isSuperAdmin()) {
            $rolesQuery->where('name', '!=', 'Super Admin');
        }

        return [
            'companies' => $this->scopeService->accessibleCompanies($actor),
            'branches' => $this->scopeService->accessibleBranches($actor),
            'departments' => Department::query()
                ->when(! $actor->isSuperAdmin(), fn ($q) => $q->where('company_id', $actor->company_id))
                ->orderBy('name')
                ->get(),
            'roles' => $rolesQuery->get(),
            'groupedPermissions' => Permission::query()->orderBy('module')->orderBy('action')->get()->groupBy('module'),
        ];
    }

    private function syncBranches(User $user, ?int $primaryBranchId, array $branchIds, User $actor): void
    {
        $validBranchIds = collect($branchIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && $actor->canAccessBranch($id));

        if ($primaryBranchId && $actor->canAccessBranch($primaryBranchId)) {
            $validBranchIds->push($primaryBranchId);
        }

        $syncPayload = [];
        foreach ($validBranchIds->unique() as $branchId) {
            $syncPayload[$branchId] = [
                'is_primary' => $primaryBranchId !== null && $branchId === $primaryBranchId,
                'can_access_financials' => $user->hasAnyRole(['Super Admin', 'Company Admin', 'Accounts Manager', 'Branch Manager', 'Franchise Owner']),
                'assigned_by' => $actor->id,
            ];
        }

        if ($syncPayload !== []) {
            $user->branches()->sync($syncPayload);
        }
    }
}
