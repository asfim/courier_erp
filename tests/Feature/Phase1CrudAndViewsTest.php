<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\Department;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1CrudAndViewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_super_admin_can_crud_companies_branches_departments_users_roles_and_view_all_pages(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        $session = ['2fa_verified_user_id' => $admin->id];

        $this->actingAs($admin)->withSession($session)->get(route('companies.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('companies.create'))->assertOk();

        $this->actingAs($admin)->withSession($session)->post(route('companies.store'), [
            'name' => 'Delta Express Ltd',
            'code' => 'DLT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ])->assertRedirect();

        $company = Company::query()->where('code', 'DLT')->firstOrFail();
        $this->actingAs($admin)->withSession($session)->get(route('companies.edit', $company))->assertOk();

        $this->actingAs($admin)->withSession($session)->get(route('branches.create'))->assertOk();
        $this->actingAs($admin)->withSession($session)->post(route('branches.store'), [
            'company_id' => $company->id,
            'name' => 'Rajshahi Regional Hub',
            'code' => 'RAJ-1',
            'branch_type' => 'regional',
            'operating_status' => 'active',
        ])->assertRedirect();

        $branch = Branch::query()->where('code', 'RAJ-1')->firstOrFail();
        $this->actingAs($admin)->withSession($session)->get(route('branches.edit', $branch))->assertOk();

        $this->actingAs($admin)->withSession($session)->get(route('departments.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('departments.create'))->assertOk();
        $this->actingAs($admin)->withSession($session)->post(route('departments.store'), [
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'name' => 'Hub Sorting',
            'code' => 'SORT',
            'status' => 'active',
        ])->assertRedirect(route('departments.index'));

        $department = Department::query()->where('code', 'SORT')->firstOrFail();
        $this->actingAs($admin)->withSession($session)->get(route('departments.edit', $department))->assertOk();

        $this->actingAs($admin)->withSession($session)->get(route('users.create'))->assertOk();
        $this->actingAs($admin)->withSession($session)->post(route('users.store'), [
            'name' => 'Rajshahi Officer',
            'email' => 'raj.officer@delta.test',
            'role' => 'Booking Officer',
            'user_type' => 'staff',
            'company_id' => $company->id,
            'primary_branch_id' => $branch->id,
            'department_id' => $department->id,
            'onboarding_mode' => 'invite',
            'status' => 'active',
        ])->assertRedirect()->assertSessionHas('invitation_url');

        $createdUser = User::query()->where('email', 'raj.officer@delta.test')->firstOrFail();
        $this->actingAs($admin)->withSession($session)->get(route('users.edit', $createdUser))->assertOk();

        $this->actingAs($admin)->withSession($session)->get(route('roles.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('roles.create'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('audit-logs.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('login-histories.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('settings.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('profile.edit'))->assertOk();
    }
}
