<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Http\Requests\StoreRoleRequest;
use App\Modules\Identity\Http\Requests\UpdateRoleRequest;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->withCount(['permissions', 'users'])
            ->orderBy('id')
            ->get();

        return view('modules.identity.roles.index', compact('roles'));
    }

    public function create(): View
    {
        $this->authorize('create', Role::class);
        $groupedPermissions = Permission::query()->orderBy('module')->orderBy('action')->get()->groupBy('module');

        return view('modules.identity.roles.create', compact('groupedPermissions'));
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $this->authorize('create', Role::class);
        $data = $request->validated();

        $role = Role::create([
            'name' => $data['name'],
            'display_name' => $data['display_name'],
            'guard_name' => 'web',
            'scope_level' => $data['scope_level'],
            'description' => $data['description'] ?? null,
            'is_system' => false,
        ]);

        $role->syncPermissions($data['permissions'] ?? []);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLogger::log('role_created', 'roles', $role, null, ['permissions' => $data['permissions'] ?? []], "Created custom role {$role->name}");

        return redirect()->route('roles.index')->with('success', "Role {$role->display_name} created.");
    }

    public function edit(Role $role): View
    {
        $this->authorize('update', $role);
        $groupedPermissions = Permission::query()->orderBy('module')->orderBy('action')->get()->groupBy('module');
        $assigned = $role->permissions()->pluck('name')->all();

        return view('modules.identity.roles.edit', compact('role', 'groupedPermissions', 'assigned'));
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $this->authorize('update', $role);
        $data = $request->validated();

        $oldPermissions = $role->permissions()->pluck('name')->all();

        $role->update([
            'display_name' => $data['display_name'],
            'scope_level' => $data['scope_level'],
            'description' => $data['description'] ?? null,
        ]);

        $newPermissions = $data['permissions'] ?? [];
        $role->syncPermissions($newPermissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLogger::log(
            'permission_changed',
            'roles',
            $role,
            ['permissions' => $oldPermissions],
            ['permissions' => $newPermissions],
            "Updated permissions for role {$role->name}",
        );

        return redirect()->route('roles.index')->with('success', "Role {$role->display_name} permissions updated.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->authorize('delete', $role);
        AuditLogger::log('role_deleted', 'roles', $role, ['name' => $role->name], null, "Deleted role {$role->name}");
        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Custom role deleted.');
    }
}
