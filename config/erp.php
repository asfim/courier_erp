<?php

return [
    'currency' => env('APP_CURRENCY', 'BDT'),
    'currency_symbol' => env('ERP_CURRENCY_SYMBOL', '৳'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Dhaka'),
    'date_format' => env('ERP_DATE_FORMAT', 'd M Y'),
    'datetime_format' => env('ERP_DATETIME_FORMAT', 'd M Y, h:i A'),
    'tracking_prefix' => env('ERP_TRACKING_PREFIX', 'CRW'),

    'security' => [
        'max_failed_login_attempts' => (int) env('ERP_MAX_FAILED_LOGINS', 5),
        'lockout_minutes' => (int) env('ERP_LOCKOUT_MINUTES', 15),
        'totp_issuer' => env('ERP_TOTP_ISSUER', 'CourierERP'),
        'invitation_expiry_hours' => 48,
    ],

    /*
     * The 16 system roles with default scope levels:
     * all | company | branch | hub | merchant | pickup_agent | delivery_man | customer | franchise
     */
    'roles' => [
        'Super Admin' => [
            'scope' => 'all',
            'description' => 'Full platform access across all companies, branches, settings, and audits.',
        ],
        'Company Admin' => [
            'scope' => 'company',
            'description' => 'Full administration within their assigned courier company.',
        ],
        'Operations Manager' => [
            'scope' => 'company',
            'description' => 'Oversees pickups, hubs, transfers, deliveries, and branch operations.',
        ],
        'Branch Manager' => [
            'scope' => 'branch',
            'description' => 'Manages assigned branch parcels, staff, pickup/delivery operations, and branch cash.',
        ],
        'Hub Manager' => [
            'scope' => 'hub',
            'description' => 'Manages hub sorting, bags/sacks, manifests, and inter-branch transfers.',
        ],
        'Booking Officer' => [
            'scope' => 'branch',
            'description' => 'Creates and edits parcel bookings and prints labels/invoices at branch counter.',
        ],
        'Pickup Manager' => [
            'scope' => 'branch',
            'description' => 'Approves merchant pickup requests and dispatches pickup agents.',
        ],
        'Pickup Agent' => [
            'scope' => 'pickup_agent',
            'description' => 'Collects parcels from merchants, verifies counts/weights, and hands over to origin branch.',
        ],
        'Delivery Manager' => [
            'scope' => 'branch',
            'description' => 'Assigns parcels to delivery men and monitors delivery load and reattempts.',
        ],
        'Delivery Man' => [
            'scope' => 'delivery_man',
            'description' => 'Delivers assigned parcels, captures POD/OTP, and collects/submits COD cash.',
        ],
        'Accounts Manager' => [
            'scope' => 'company',
            'description' => 'Manages COD reconciliation, merchant settlements, vouchers, ledgers, and accounting reports.',
        ],
        'HR Manager' => [
            'scope' => 'company',
            'description' => 'Manages employees, attendance, leaves, advances, commissions, and payroll.',
        ],
        'Support Agent' => [
            'scope' => 'company',
            'description' => 'Handles customer and merchant support tickets and parcel issue resolutions.',
        ],
        'Merchant' => [
            'scope' => 'merchant',
            'description' => 'Dedicated merchant portal for bookings, tracking, pickups, wallet, settlements, and API keys.',
        ],
        'Customer' => [
            'scope' => 'customer',
            'description' => 'Customer portal for parcel tracking, delivery history, address book, and complaints.',
        ],
        'Franchise Owner' => [
            'scope' => 'franchise',
            'description' => 'Manages franchise branch operations, assigned parcels, staff, and franchise financials.',
        ],
    ],

    'permission_actions' => [
        'view',
        'create',
        'edit',
        'delete',
        'approve',
        'reject',
        'assign',
        'receive',
        'dispatch',
        'export',
        'print',
        'settle',
        'manage_settings',
    ],

    'modules' => [
        'dashboard' => ['label' => 'Dashboard', 'actions' => ['view', 'export']],
        'companies' => ['label' => 'Companies', 'actions' => ['view', 'create', 'edit', 'delete', 'manage_settings']],
        'branches' => ['label' => 'Branches', 'actions' => ['view', 'create', 'edit', 'delete', 'assign', 'manage_settings']],
        'departments' => ['label' => 'Departments', 'actions' => ['view', 'create', 'edit', 'delete']],
        'users' => ['label' => 'Users & Staff', 'actions' => ['view', 'create', 'edit', 'delete', 'assign', 'approve']],
        'roles' => ['label' => 'Roles & Permissions', 'actions' => ['view', 'create', 'edit', 'delete', 'assign', 'manage_settings']],
        'audit_logs' => ['label' => 'Audit & Login Logs', 'actions' => ['view', 'export']],
        'settings' => ['label' => 'System Settings', 'actions' => ['view', 'edit', 'manage_settings']],
        'locations' => ['label' => 'Locations & Zones', 'actions' => ['view', 'create', 'edit', 'delete']],
        'merchants' => ['label' => 'Merchants', 'actions' => ['view', 'create', 'edit', 'delete', 'approve', 'reject', 'export']],
        'customers' => ['label' => 'Customers', 'actions' => ['view', 'create', 'edit', 'delete', 'export']],
        'parcels' => ['label' => 'Parcel Booking & Tracking', 'actions' => ['view', 'create', 'edit', 'delete', 'approve', 'reject', 'assign', 'receive', 'dispatch', 'export', 'print']],
        'pickups' => ['label' => 'Pickup Management', 'actions' => ['view', 'create', 'edit', 'approve', 'reject', 'assign', 'receive', 'export', 'print']],
        'hubs' => ['label' => 'Hub & Transfers', 'actions' => ['view', 'create', 'edit', 'delete', 'approve', 'reject', 'assign', 'receive', 'dispatch', 'export', 'print']],
        'deliveries' => ['label' => 'Delivery Management', 'actions' => ['view', 'create', 'edit', 'assign', 'receive', 'export', 'print']],
        'cod' => ['label' => 'COD Management', 'actions' => ['view', 'create', 'approve', 'reject', 'receive', 'settle', 'export']],
        'settlements' => ['label' => 'Merchant Wallet & Settlements', 'actions' => ['view', 'create', 'approve', 'reject', 'settle', 'export', 'print']],
        'pricing' => ['label' => 'Delivery Pricing', 'actions' => ['view', 'create', 'edit', 'delete', 'manage_settings']],
        'returns' => ['label' => 'Return & Exchange', 'actions' => ['view', 'create', 'edit', 'approve', 'reject', 'assign', 'receive', 'dispatch', 'export']],
        'accounting' => ['label' => 'Accounting & Finance', 'actions' => ['view', 'create', 'edit', 'approve', 'reject', 'export', 'print', 'manage_settings']],
        'hr' => ['label' => 'HR & Payroll', 'actions' => ['view', 'create', 'edit', 'delete', 'approve', 'reject', 'settle', 'export', 'print']],
        'fleet' => ['label' => 'Vehicle & Fleet', 'actions' => ['view', 'create', 'edit', 'delete', 'assign', 'export']],
        'support' => ['label' => 'Customer Support', 'actions' => ['view', 'create', 'edit', 'assign', 'export']],
        'reports' => ['label' => 'Reports & Analytics', 'actions' => ['view', 'export', 'print']],
        'api_webhooks' => ['label' => 'API & Webhooks', 'actions' => ['view', 'create', 'edit', 'delete', 'manage_settings']],
        'financials' => ['label' => 'Sensitive Financial Data', 'actions' => ['view', 'export']],
    ],
];
