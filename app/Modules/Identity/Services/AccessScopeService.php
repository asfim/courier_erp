<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Illuminate\Support\Collection;

class AccessScopeService
{
    public function activeCompanyId(User $user): ?int
    {
        $sessionCompanyId = session('active_company_id');
        if ($user->isSuperAdmin()) {
            if ($sessionCompanyId && Company::query()->whereKey($sessionCompanyId)->exists()) {
                return (int) $sessionCompanyId;
            }

            return $user->company_id ? (int) $user->company_id : null;
        }

        return $user->company_id ? (int) $user->company_id : null;
    }

    public function activeBranchId(User $user): ?int
    {
        $sessionBranchId = session('active_branch_id');
        if ($sessionBranchId && $user->canAccessBranch((int) $sessionBranchId)) {
            return (int) $sessionBranchId;
        }

        if ($user->primary_branch_id && $user->canAccessBranch((int) $user->primary_branch_id)) {
            return (int) $user->primary_branch_id;
        }

        $accessible = $user->accessibleBranchIds();

        return $accessible[0] ?? null;
    }

    public function accessibleCompanies(User $user): Collection
    {
        $query = Company::query()->orderBy('name');
        if (! $user->isSuperAdmin()) {
            $query->where('id', $user->company_id ?? -1);
        }

        return $query->get();
    }

    public function accessibleBranches(User $user, ?int $companyId = null): Collection
    {
        $query = Branch::query()->accessibleBy($user)->orderBy('name');
        if ($companyId) {
            $query->where('company_id', $companyId);
        }

        return $query->get();
    }

    public function dashboardVariant(User $user): string
    {
        if ($user->hasRole('Delivery Man')) {
            return 'delivery_man';
        }
        if ($user->hasRole('Pickup Agent')) {
            return 'pickup_agent';
        }
        if ($user->hasRole('Merchant')) {
            return 'merchant';
        }
        if ($user->hasRole('Customer')) {
            return 'customer';
        }
        if ($user->hasRole('Hub Manager')) {
            return 'hub';
        }
        if ($user->hasAnyRole(['Branch Manager', 'Franchise Owner', 'Booking Officer', 'Pickup Manager', 'Delivery Manager'])) {
            return 'branch';
        }

        return 'executive';
    }

    /**
     * Build permission-aware navigation groups for the unified Bootstrap 5 sidebar.
     *
     * @return list<array<string, mixed>>
     */
    public function navigationMenu(User $user): array
    {
        $sections = [
            [
                'heading' => 'Workspace',
                'items' => [
                    [
                        'label' => $this->dashboardLabel($user),
                        'icon' => 'bi-speedometer2',
                        'route' => 'dashboard',
                        'active' => 'dashboard',
                        'visible' => $user->can('dashboard.view'),
                    ],
                ],
            ],
            [
                'heading' => 'Courier Operations',
                'items' => [
                    [
                        'label' => 'Parcels & Tracking',
                        'icon' => 'bi-box-seam',
                        'route' => 'parcels.index',
                        'active' => 'parcels.*',
                        'visible' => $user->can('parcels.view'),
                    ],
                    [
                        'label' => 'Book New Parcel',
                        'icon' => 'bi-plus-square',
                        'route' => 'parcels.create',
                        'active' => 'parcels.create',
                        'visible' => $user->can('parcels.create'),
                    ],
                    [
                        'label' => $user->hasRole('Pickup Agent') ? 'My Assigned Pickups' : 'Pickup Requests',
                        'icon' => 'bi-truck-flatbed',
                        'route' => 'pickups.index',
                        'active' => 'pickups.*',
                        'visible' => $user->can('pickups.view'),
                    ],
                    [
                        'label' => 'Barcode Scanner',
                        'icon' => 'bi-upc-scan',
                        'route' => 'scans.index',
                        'active' => 'scans.*',
                        'visible' => $user->can('parcels.receive') || $user->can('hubs.receive') || $user->can('hubs.dispatch'),
                    ],
                    [
                        'label' => 'Hubs & Sorting',
                        'icon' => 'bi-building-gear',
                        'route' => 'hubs.index',
                        'active' => 'hubs.*',
                        'visible' => $user->can('hubs.view'),
                    ],
                    [
                        'label' => 'Bags & Sacks',
                        'icon' => 'bi-bag-check',
                        'route' => 'bags.index',
                        'active' => 'bags.*',
                        'visible' => $user->can('hubs.view'),
                    ],
                    [
                        'label' => 'Transfers & Manifests',
                        'icon' => 'bi-arrow-left-right',
                        'route' => 'transfers.index',
                        'active' => 'transfers.*',
                        'visible' => $user->can('hubs.view'),
                    ],
                    [
                        'label' => $user->hasRole('Delivery Man') ? 'Assigned Parcels' : 'Delivery Operations',
                        'icon' => 'bi-bicycle',
                        'route' => 'deliveries.index',
                        'active' => 'deliveries.*',
                        'visible' => $user->can('deliveries.view'),
                    ],
                    [
                        'label' => 'Returns & Exchanges',
                        'icon' => 'bi-arrow-return-left',
                        'route' => 'returns.index',
                        'active' => 'returns.*',
                        'visible' => $user->can('returns.view'),
                    ],
                    [
                        'label' => $user->hasRole('Delivery Man') ? 'Cash Submission' : 'COD & Cash Deposits',
                        'icon' => 'bi-cash-coin',
                        'route' => $user->hasRole('Delivery Man') ? 'cod.deposits' : 'cod.index',
                        'active' => 'cod.*',
                        'visible' => $user->can('cod.view'),
                    ],
                    [
                        'label' => $user->hasRole('Merchant') ? 'My Wallet & Settlements' : 'Merchant Settlements',
                        'icon' => 'bi-wallet2',
                        'route' => $user->hasRole('Merchant') ? 'settlements.my-wallet' : 'settlements.index',
                        'active' => 'settlements.*',
                        'visible' => $user->can('settlements.view'),
                    ],
                    [
                        'label' => 'Merchants',
                        'icon' => 'bi-shop',
                        'route' => 'merchants.index',
                        'active' => 'merchants.*',
                        'visible' => $user->can('merchants.view'),
                    ],
                    [
                        'label' => 'Customers',
                        'icon' => 'bi-person-lines-fill',
                        'route' => 'customers.index',
                        'active' => 'customers.*',
                        'visible' => $user->can('customers.view'),
                    ],
                    [
                        'label' => 'My Portal & Addresses',
                        'icon' => 'bi-person-heart',
                        'route' => 'customer.portal',
                        'active' => 'customer.portal*',
                        'visible' => $user->hasRole('Customer'),
                    ],
                    [
                        'label' => 'Locations & Zones',
                        'icon' => 'bi-geo-alt',
                        'route' => 'locations.index',
                        'active' => 'locations.*',
                        'visible' => $user->can('locations.view'),
                    ],
                    [
                        'label' => 'Pricing & Rate Engine',
                        'icon' => 'bi-tags',
                        'route' => 'pricing.index',
                        'active' => 'pricing.*',
                        'visible' => $user->can('pricing.view'),
                    ],
                    [
                        'label' => 'Accounting & GL',
                        'icon' => 'bi-journal-bookmark-fill',
                        'route' => 'accounting.index',
                        'active' => 'accounting.*',
                        'visible' => $user->can('accounting.view'),
                    ],
                    [
                        'label' => 'HR & Payroll',
                        'icon' => 'bi-person-vcard',
                        'route' => 'hr.index',
                        'active' => 'hr.index*',
                        'visible' => $user->can('hr.view'),
                    ],
                    [
                        'label' => 'My Attendance',
                        'icon' => 'bi-calendar-check',
                        'route' => 'hr.my-attendance',
                        'active' => 'hr.my-attendance*',
                        'visible' => ($user->user_type === 'staff' || $user->hasAnyRole(['Delivery Man', 'Pickup Agent'])) && ! $user->hasAnyRole(['Merchant', 'Customer']),
                    ],
                    [
                        'label' => 'Fleet & Vehicles',
                        'icon' => 'bi-truck',
                        'route' => 'fleet.index',
                        'active' => 'fleet.*',
                        'visible' => $user->can('fleet.view'),
                    ],
                    [
                        'label' => 'Support Helpdesk',
                        'icon' => 'bi-life-preserver',
                        'route' => 'support.index',
                        'active' => 'support.*',
                        'visible' => $user->can('support.view'),
                    ],
                    [
                        'label' => 'API & Webhooks',
                        'icon' => 'bi-code-slash',
                        'route' => 'integrations.index',
                        'active' => 'integrations.*',
                        'visible' => $user->can('api_webhooks.view'),
                    ],
                    [
                        'label' => 'Notifications',
                        'icon' => 'bi-bell',
                        'route' => 'notifications.index',
                        'active' => 'notifications.*',
                        'visible' => true,
                    ],
                    [
                        'label' => 'Reports & Analytics',
                        'icon' => 'bi-bar-chart-line',
                        'route' => 'reports.index',
                        'active' => 'reports.*',
                        'visible' => $user->can('reports.view'),
                    ],
                ],
            ],
            [
                'heading' => 'Booking Masters',
                'items' => [
                    [
                        'label' => 'Company, Branch & Merchant',
                        'icon' => 'bi-sliders2-vertical',
                        'route' => 'booking-setup.index',
                        'active' => 'booking-setup.*',
                        'visible' => ! $user->hasAnyRole(['Merchant', 'Customer'])
                            && ($user->can('companies.view') || $user->can('branches.view') || $user->can('merchants.view')),
                    ],
                ],
            ],
            [
                'heading' => 'Organization',
                'items' => [
                    [
                        'label' => 'Companies',
                        'icon' => 'bi-building',
                        'route' => 'companies.index',
                        'active' => 'companies.*',
                        'visible' => $user->can('companies.view'),
                    ],
                    [
                        'label' => 'Branches',
                        'icon' => 'bi-diagram-3',
                        'route' => 'branches.index',
                        'active' => 'branches.*',
                        'visible' => $user->can('branches.view'),
                    ],
                    [
                        'label' => 'Departments',
                        'icon' => 'bi-collection',
                        'route' => 'departments.index',
                        'active' => 'departments.*',
                        'visible' => $user->can('departments.view'),
                    ],
                ],
            ],
            [
                'heading' => 'Access & Security',
                'items' => [
                    [
                        'label' => 'Users & Staff',
                        'icon' => 'bi-people',
                        'route' => 'users.index',
                        'active' => 'users.*',
                        'visible' => $user->can('users.view'),
                    ],
                    [
                        'label' => 'Roles & Permissions',
                        'icon' => 'bi-shield-lock',
                        'route' => 'roles.index',
                        'active' => 'roles.*',
                        'visible' => $user->can('roles.view'),
                    ],
                    [
                        'label' => 'Audit Logs',
                        'icon' => 'bi-journal-check',
                        'route' => 'audit-logs.index',
                        'active' => 'audit-logs.*',
                        'visible' => $user->can('audit_logs.view'),
                    ],
                    [
                        'label' => 'Login History',
                        'icon' => 'bi-clock-history',
                        'route' => 'login-histories.index',
                        'active' => 'login-histories.*',
                        'visible' => $user->can('audit_logs.view'),
                    ],
                ],
            ],
            [
                'heading' => 'Configuration & Account',
                'items' => [
                    [
                        'label' => 'System Settings',
                        'icon' => 'bi-sliders',
                        'route' => 'settings.index',
                        'active' => 'settings.*',
                        'visible' => $user->can('settings.view'),
                    ],
                    [
                        'label' => 'My Profile & Security',
                        'icon' => 'bi-person-badge',
                        'route' => 'profile.edit',
                        'active' => 'profile.*',
                        'visible' => true,
                    ],
                ],
            ],
        ];

        $filtered = [];
        foreach ($sections as $section) {
            $visibleItems = array_values(array_filter($section['items'], fn (array $item) => $item['visible']));
            if ($visibleItems !== []) {
                $section['items'] = $visibleItems;
                $filtered[] = $section;
            }
        }

        return $filtered;
    }

    private function dashboardLabel(User $user): string
    {
        return match ($this->dashboardVariant($user)) {
            'delivery_man', 'pickup_agent' => 'My Dashboard',
            'merchant' => 'Merchant Dashboard',
            'customer' => 'Customer Portal',
            'branch' => 'Branch Dashboard',
            'hub' => 'Hub Dashboard',
            default => 'Dashboard',
        };
    }
}
