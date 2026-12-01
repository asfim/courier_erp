<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $modules = config('erp.modules', []);
        $allPermissionNames = [];

        foreach ($modules as $moduleKey => $moduleConfig) {
            foreach ($moduleConfig['actions'] as $action) {
                $name = "{$moduleKey}.{$action}";
                $allPermissionNames[] = $name;

                Permission::query()->updateOrCreate(
                    ['name' => $name, 'guard_name' => 'web'],
                    [
                        'module' => $moduleKey,
                        'action' => $action,
                        'display_name' => ucwords(str_replace('_', ' ', $action)).' '.$moduleConfig['label'],
                    ],
                );
            }
        }

        $rolePermissions = $this->rolePermissionMap($allPermissionNames);

        foreach (config('erp.roles', []) as $roleName => $meta) {
            $role = Role::query()->updateOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                [
                    'display_name' => $roleName,
                    'scope_level' => $meta['scope'],
                    'description' => $meta['description'],
                    'is_system' => true,
                ],
            );

            $role->syncPermissions($rolePermissions[$roleName] ?? []);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $all
     * @return array<string, list<string>>
     */
    private function rolePermissionMap(array $all): array
    {
        $byPrefix = function (array $prefixes) use ($all): array {
            return array_values(array_filter($all, function (string $perm) use ($prefixes): bool {
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($perm, $prefix.'.')) {
                        return true;
                    }
                }

                return false;
            }));
        };

        return [
            'Super Admin' => $all,
            'Company Admin' => array_values(array_diff($all, ['companies.create', 'companies.delete'])),
            'Operations Manager' => array_merge(
                $byPrefix(['dashboard', 'locations', 'parcels', 'pickups', 'hubs', 'deliveries', 'returns', 'fleet', 'reports']),
                ['branches.view', 'departments.view', 'users.view', 'merchants.view', 'customers.view', 'support.view'],
            ),
            'Branch Manager' => array_merge(
                ['dashboard.view', 'dashboard.export', 'branches.view', 'branches.edit', 'branches.assign', 'departments.view'],
                ['users.view', 'users.create', 'users.edit', 'locations.view', 'merchants.view', 'customers.view', 'customers.create'],
                $byPrefix(['parcels', 'pickups', 'deliveries', 'returns']),
                ['cod.view', 'cod.receive', 'reports.view', 'reports.export', 'reports.print', 'financials.view'],
            ),
            'Hub Manager' => array_merge(
                ['dashboard.view', 'branches.view', 'locations.view', 'reports.view'],
                $byPrefix(['hubs']),
                ['parcels.view', 'parcels.receive', 'parcels.dispatch', 'parcels.print', 'returns.view', 'returns.receive'],
            ),
            'Booking Officer' => [
                'dashboard.view',
                'locations.view',
                'customers.view',
                'customers.create',
                'parcels.view',
                'parcels.create',
                'parcels.edit',
                'parcels.print',
            ],
            'Pickup Manager' => array_merge(
                ['dashboard.view', 'users.view', 'merchants.view', 'locations.view', 'reports.view'],
                $byPrefix(['pickups']),
                ['parcels.view', 'parcels.receive', 'parcels.assign'],
            ),
            'Pickup Agent' => [
                'dashboard.view',
                'pickups.view',
                'pickups.receive',
                'parcels.view',
                'parcels.print',
            ],
            'Delivery Manager' => array_merge(
                ['dashboard.view', 'users.view', 'locations.view', 'reports.view'],
                $byPrefix(['deliveries']),
                ['parcels.view', 'parcels.assign', 'cod.view', 'cod.receive'],
            ),
            'Delivery Man' => [
                'dashboard.view',
                'deliveries.view',
                'deliveries.edit',
                'cod.view',
                'cod.create',
                'parcels.view',
            ],
            'Accounts Manager' => array_merge(
                $byPrefix(['dashboard', 'cod', 'settlements', 'accounting', 'reports', 'financials']),
                ['pricing.view', 'merchants.view', 'branches.view'],
            ),
            'HR Manager' => array_merge(
                ['dashboard.view', 'branches.view', 'reports.view', 'reports.export', 'reports.print'],
                $byPrefix(['departments', 'users', 'hr']),
            ),
            'Support Agent' => array_merge(
                ['dashboard.view', 'parcels.view', 'customers.view', 'merchants.view'],
                $byPrefix(['support']),
            ),
            'Merchant' => [
                'dashboard.view',
                'parcels.view',
                'parcels.create',
                'parcels.edit',
                'parcels.print',
                'pickups.view',
                'pickups.create',
                'settlements.view',
                'returns.view',
                'returns.create',
                'support.view',
                'support.create',
                'api_webhooks.view',
                'reports.view',
            ],
            'Customer' => [
                'dashboard.view',
                'parcels.view',
                'returns.view',
                'returns.create',
                'support.view',
                'support.create',
            ],
            'Franchise Owner' => array_merge(
                $byPrefix(['dashboard', 'parcels', 'pickups', 'deliveries', 'cod', 'reports']),
                ['branches.view', 'branches.edit', 'users.view', 'users.create', 'users.edit', 'financials.view'],
            ),
        ];
    }
}
