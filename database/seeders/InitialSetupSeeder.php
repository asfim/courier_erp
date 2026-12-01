<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Hub\Models\Hub;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\Department;
use App\Modules\System\Services\SettingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class InitialSetupSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->firstOrCreate(
            ['code' => 'CRW'],
            [
                'name' => 'CourierWave Logistics Ltd.',
                'address' => 'Plot 14, Road 11, Banani, Dhaka 1213',
                'phone' => '+8801700000000',
                'email' => 'ops@courierwave.local',
                'website' => 'https://courierwave.local',
                'registration_number' => 'REG-BD-2026-001',
                'tax_number' => 'BIN-001245789',
                'currency' => 'BDT',
                'timezone' => 'Asia/Dhaka',
                'status' => 'active',
            ],
        );

        $dhakaMain = Branch::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'DHK-MAIN'],
            [
                'name' => 'Dhaka Head Office & Main Branch',
                'branch_type' => 'main',
                'phone' => '+8801700000001',
                'email' => 'dhaka.main@courierwave.local',
                'address' => 'Tejgaon Industrial Area, Dhaka 1208',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'upazila' => 'Tejgaon',
                'area' => 'Tejgaon I/A',
                'opening_date' => '2026-01-01',
                'operating_status' => 'active',
                'is_head_office' => true,
            ],
        );

        $ctgDelivery = Branch::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'CTG-DEL'],
            [
                'name' => 'Chattogram Delivery Branch',
                'branch_type' => 'delivery',
                'phone' => '+8801700000002',
                'email' => 'ctg.delivery@courierwave.local',
                'address' => 'Agrabad Commercial Area, Chattogram',
                'division' => 'Chattogram',
                'district' => 'Chattogram',
                'upazila' => 'Double Mooring',
                'area' => 'Agrabad',
                'opening_date' => '2026-02-01',
                'operating_status' => 'active',
                'is_head_office' => false,
            ],
        );

        $opsDept = Department::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'OPS'],
            ['branch_id' => $dhakaMain->id, 'name' => 'Operations & Hub', 'status' => 'active'],
        );

        $fleetDept = Department::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'DEL'],
            ['branch_id' => $dhakaMain->id, 'name' => 'Delivery Operations', 'status' => 'active'],
        );

        $superAdmin = User::query()->firstOrCreate(
            ['email' => 'superadmin@couriererp.local'],
            [
                'company_id' => $company->id,
                'primary_branch_id' => $dhakaMain->id,
                'department_id' => $opsDept->id,
                'name' => 'System Super Admin',
                'user_type' => 'super_admin',
                'phone' => '01700000001',
                'employee_code' => 'EMP-0001',
                'password' => Hash::make('Admin@123456'),
                'email_verified_at' => now(),
                'status' => 'active',
            ],
        );
        $superAdmin->syncRoles(['Super Admin']);

        $branchManager = User::query()->firstOrCreate(
            ['email' => 'dhaka.manager@couriererp.local'],
            [
                'company_id' => $company->id,
                'primary_branch_id' => $dhakaMain->id,
                'department_id' => $opsDept->id,
                'name' => 'Dhaka Branch Manager',
                'user_type' => 'staff',
                'phone' => '01700000002',
                'employee_code' => 'EMP-0002',
                'password' => Hash::make('Manager@123456'),
                'email_verified_at' => now(),
                'status' => 'active',
            ],
        );
        $branchManager->syncRoles(['Branch Manager']);
        $branchManager->branches()->syncWithoutDetaching([
            $dhakaMain->id => ['is_primary' => true, 'can_access_financials' => true],
        ]);

        if (! $dhakaMain->manager_id) {
            $dhakaMain->update(['manager_id' => $branchManager->id]);
        }

        $deliveryMan = User::query()->firstOrCreate(
            ['email' => 'rider.dhaka@couriererp.local'],
            [
                'company_id' => $company->id,
                'primary_branch_id' => $dhakaMain->id,
                'department_id' => $fleetDept->id,
                'name' => 'Karim Delivery Rider',
                'user_type' => 'staff',
                'phone' => '01700000003',
                'employee_code' => 'EMP-0003',
                'password' => Hash::make('Rider@123456'),
                'email_verified_at' => now(),
                'status' => 'active',
            ],
        );
        $deliveryMan->syncRoles(['Delivery Man']);
        $deliveryMan->branches()->syncWithoutDetaching([
            $dhakaMain->id => ['is_primary' => true, 'can_access_financials' => false],
        ]);

        $ctgManager = User::query()->firstOrCreate(
            ['email' => 'ctg.manager@couriererp.local'],
            [
                'company_id' => $company->id,
                'primary_branch_id' => $ctgDelivery->id,
                'department_id' => $opsDept->id,
                'name' => 'Chattogram Branch Manager',
                'user_type' => 'staff',
                'phone' => '01700000004',
                'employee_code' => 'EMP-0004',
                'password' => Hash::make('Manager@123456'),
                'email_verified_at' => now(),
                'status' => 'active',
            ],
        );
        $ctgManager->syncRoles(['Branch Manager']);
        $ctgManager->branches()->syncWithoutDetaching([
            $ctgDelivery->id => ['is_primary' => true, 'can_access_financials' => true],
        ]);

        if (! $ctgDelivery->manager_id) {
            $ctgDelivery->update(['manager_id' => $ctgManager->id]);
        }

        $merchantUser = User::query()->firstOrCreate(
            ['email' => 'merchant@couriererp.local'],
            [
                'company_id' => $company->id,
                'primary_branch_id' => $dhakaMain->id,
                'name' => 'UrbanStyle Owner',
                'user_type' => 'merchant',
                'phone' => '01700000005',
                'password' => Hash::make('Merchant@123456'),
                'email_verified_at' => now(),
                'status' => 'active',
            ],
        );
        $merchantUser->syncRoles(['Merchant']);

        if (Schema::hasTable('merchants')) {
            Merchant::query()->firstOrCreate(
                ['merchant_code' => 'MRC-00001'],
                [
                    'company_id' => $company->id,
                    'assigned_branch_id' => $dhakaMain->id,
                    'user_id' => $merchantUser->id,
                    'business_name' => 'UrbanStyle BD',
                    'owner_name' => 'UrbanStyle Owner',
                    'business_type' => 'ecommerce',
                    'phone' => '01700000005',
                    'email' => 'merchant@couriererp.local',
                    'address' => 'House 18, Road 11, Banani, Dhaka',
                    'mobile_banking_provider' => 'bkash',
                    'mobile_banking_number' => '01700000005',
                    'settlement_cycle' => 'weekly',
                    'cod_charge_percent' => '1.00',
                    'return_charge_percent' => '0.00',
                    'status' => 'active',
                    'approved_by' => $superAdmin->id,
                    'approved_at' => now(),
                ],
            );
        }

        $pickupAgent = User::query()->firstOrCreate(
            ['email' => 'pickup.dhaka@couriererp.local'],
            [
                'company_id' => $company->id,
                'primary_branch_id' => $dhakaMain->id,
                'department_id' => $opsDept->id,
                'name' => 'Rafiq Pickup Agent',
                'user_type' => 'staff',
                'phone' => '01700000006',
                'employee_code' => 'EMP-0005',
                'password' => Hash::make('Pickup@123456'),
                'email_verified_at' => now(),
                'status' => 'active',
            ],
        );
        $pickupAgent->syncRoles(['Pickup Agent']);
        $pickupAgent->branches()->syncWithoutDetaching([$dhakaMain->id => ['is_primary' => true]]);

        $hubManager = User::query()->firstOrCreate(
            ['email' => 'hub.dhaka@couriererp.local'],
            [
                'company_id' => $company->id,
                'primary_branch_id' => $dhakaMain->id,
                'department_id' => $opsDept->id,
                'name' => 'Dhaka Central Hub Manager',
                'user_type' => 'staff',
                'phone' => '01700000007',
                'employee_code' => 'EMP-0006',
                'password' => Hash::make('Hub@123456'),
                'email_verified_at' => now(),
                'status' => 'active',
            ],
        );
        $hubManager->syncRoles(['Hub Manager']);
        $hubManager->branches()->syncWithoutDetaching([$dhakaMain->id => ['is_primary' => true]]);

        if (Schema::hasTable('hubs')) {
            Hub::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => 'HUB-DHK-01'],
                [
                    'branch_id' => $dhakaMain->id,
                    'manager_id' => $hubManager->id,
                    'name' => 'Dhaka Central Sorting Hub',
                    'hub_type' => 'main',
                    'phone' => '+8801700000007',
                    'address' => 'Tejgaon Central Logistics Hub, Dhaka',
                    'division' => 'Dhaka',
                    'district' => 'Dhaka',
                    'status' => 'active',
                ],
            );
        }

        /** @var SettingService $settings */
        $settings = app(SettingService::class);
        $defaults = [
            ['general', 'app_title', 'CourierWave Logistics ERP', 'string'],
            ['general', 'currency', 'BDT', 'string'],
            ['general', 'currency_symbol', '৳', 'string'],
            ['general', 'timezone', 'Asia/Dhaka', 'string'],
            ['general', 'date_format', 'd M Y', 'string'],
            ['parcel', 'tracking_prefix', 'CRW', 'string'],
            ['parcel', 'default_weight_kg', '1.000', 'decimal'],
            ['parcel', 'max_weight_kg', '100.000', 'decimal'],
            ['security', 'max_failed_login_attempts', '5', 'integer'],
            ['security', 'lockout_minutes', '15', 'integer'],
            ['security', 'enforce_2fa_for_admins', '0', 'boolean'],
        ];

        foreach ($defaults as [$group, $key, $value, $type]) {
            if ($settings->get($group, $key) === null) {
                $settings->set($group, $key, $value, $type, false, null, $superAdmin->id);
            }
        }
    }
}
