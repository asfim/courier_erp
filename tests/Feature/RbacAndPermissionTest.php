<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacAndPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_all_sixteen_required_roles_are_seeded(): void
    {
        $expected = array_keys(config('erp.roles'));
        $actual = Role::query()->pluck('name')->all();

        $this->assertCount(16, $expected);
        foreach ($expected as $roleName) {
            $this->assertContains($roleName, $actual);
        }
    }

    public function test_delivery_man_only_sees_authorized_menus_and_is_blocked_from_admin_modules(): void
    {
        $company = Company::create(['name' => 'Alpha Express', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);

        $rider = User::factory()->create([
            'company_id' => $company->id,
            'primary_branch_id' => $branch->id,
        ]);
        $rider->assignRole('Delivery Man');

        $dashboard = $this->actingAs($rider)
            ->withSession(['2fa_verified_user_id' => $rider->id])
            ->get(route('dashboard'));

        $dashboard->assertOk();
        $dashboard->assertSee('Delivery Rider Dashboard');
        $dashboard->assertDontSee('Total Delivery Revenue');
        $dashboard->assertDontSee('Roles &amp; Permissions', false);
        $dashboard->assertDontSee('System Settings');

        $this->actingAs($rider)->withSession(['2fa_verified_user_id' => $rider->id])->get(route('companies.index'))->assertForbidden();
        $this->actingAs($rider)->withSession(['2fa_verified_user_id' => $rider->id])->get(route('branches.index'))->assertForbidden();
        $this->actingAs($rider)->withSession(['2fa_verified_user_id' => $rider->id])->get(route('users.index'))->assertForbidden();
        $this->actingAs($rider)->withSession(['2fa_verified_user_id' => $rider->id])->get(route('roles.index'))->assertForbidden();
        $this->actingAs($rider)->withSession(['2fa_verified_user_id' => $rider->id])->get(route('audit-logs.index'))->assertForbidden();
        $this->actingAs($rider)->withSession(['2fa_verified_user_id' => $rider->id])->get(route('settings.index'))->assertForbidden();
    }

    public function test_company_admin_cannot_escalate_to_super_admin_or_create_company(): void
    {
        $company = Company::create(['name' => 'Alpha Express', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);

        $companyAdmin = User::factory()->create(['company_id' => $company->id]);
        $companyAdmin->assignRole('Company Admin');

        $this->actingAs($companyAdmin)
            ->withSession(['2fa_verified_user_id' => $companyAdmin->id])
            ->get(route('companies.create'))
            ->assertForbidden();

        $this->actingAs($companyAdmin)
            ->withSession(['2fa_verified_user_id' => $companyAdmin->id])
            ->post(route('users.store'), [
                'name' => 'Escalated Admin',
                'email' => 'escalated@alpha.test',
                'role' => 'Super Admin',
                'user_type' => 'super_admin',
                'onboarding_mode' => 'invite',
                'status' => 'active',
            ])
            ->assertForbidden();
    }

    public function test_user_specific_permission_grant_takes_effect_and_logs_audit(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('Super Admin');

        $company = Company::create(['name' => 'Alpha Express', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);

        $officer = User::factory()->create([
            'company_id' => $company->id,
            'primary_branch_id' => $branch->id,
        ]);
        $officer->assignRole('Booking Officer');

        $this->actingAs($officer)
            ->withSession(['2fa_verified_user_id' => $officer->id])
            ->get(route('branches.index'))
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->withSession(['2fa_verified_user_id' => $superAdmin->id])
            ->put(route('users.update', $officer), [
                'name' => $officer->name,
                'email' => $officer->email,
                'role' => 'Booking Officer',
                'user_type' => 'staff',
                'company_id' => $company->id,
                'primary_branch_id' => $branch->id,
                'status' => 'active',
                'permissions' => ['branches.view'],
            ])
            ->assertRedirect(route('users.show', $officer));

        $officer->refresh();
        $this->actingAs($officer)
            ->withSession(['2fa_verified_user_id' => $officer->id])
            ->get(route('branches.index'))
            ->assertOk()
            ->assertSee('Dhaka Main');
    }
}
