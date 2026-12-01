<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyAndBranchIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_company_admin_is_isolated_to_their_own_company(): void
    {
        $companyA = Company::create(['name' => 'Alpha Courier', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $companyB = Company::create(['name' => 'Beta Logistics', 'code' => 'BET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);

        $adminA = User::factory()->create(['company_id' => $companyA->id]);
        $adminA->assignRole('Company Admin');

        $this->actingAs($adminA)
            ->withSession(['2fa_verified_user_id' => $adminA->id])
            ->get(route('companies.show', $companyA))
            ->assertOk();

        $this->actingAs($adminA)
            ->withSession(['2fa_verified_user_id' => $adminA->id])
            ->get(route('companies.show', $companyB))
            ->assertForbidden();
    }

    public function test_branch_manager_cannot_access_or_switch_to_unauthorized_branch(): void
    {
        $company = Company::create(['name' => 'Alpha Courier', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch1 = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka North', 'code' => 'DHK-N', 'branch_type' => 'main', 'operating_status' => 'active']);
        $branch2 = Branch::create(['company_id' => $company->id, 'name' => 'Sylhet Branch', 'code' => 'SYL-1', 'branch_type' => 'delivery', 'operating_status' => 'active']);

        $manager1 = User::factory()->create([
            'company_id' => $company->id,
            'primary_branch_id' => $branch1->id,
        ]);
        $manager1->assignRole('Branch Manager');

        $staff2 = User::factory()->create([
            'company_id' => $company->id,
            'primary_branch_id' => $branch2->id,
        ]);
        $staff2->assignRole('Booking Officer');

        $this->actingAs($manager1)
            ->withSession(['2fa_verified_user_id' => $manager1->id])
            ->get(route('branches.show', $branch1))
            ->assertOk();

        $this->actingAs($manager1)
            ->withSession(['2fa_verified_user_id' => $manager1->id])
            ->get(route('branches.show', $branch2))
            ->assertForbidden();

        $this->actingAs($manager1)
            ->withSession(['2fa_verified_user_id' => $manager1->id])
            ->post(route('context.switch'), ['branch_id' => $branch2->id])
            ->assertForbidden();

        $this->actingAs($manager1)
            ->withSession(['2fa_verified_user_id' => $manager1->id])
            ->get(route('users.show', $staff2))
            ->assertForbidden();
    }

    public function test_branch_staff_assignment_rejects_cross_company_users(): void
    {
        $companyA = Company::create(['name' => 'Alpha Courier', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $companyB = Company::create(['name' => 'Beta Logistics', 'code' => 'BET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branchA = Branch::create(['company_id' => $companyA->id, 'name' => 'Dhaka North', 'code' => 'DHK-N', 'branch_type' => 'main', 'operating_status' => 'active']);

        $superAdmin = User::factory()->create(['company_id' => $companyA->id]);
        $superAdmin->assignRole('Super Admin');

        $foreignUser = User::factory()->create(['company_id' => $companyB->id]);
        $foreignUser->assignRole('Booking Officer');

        $this->actingAs($superAdmin)
            ->withSession(['2fa_verified_user_id' => $superAdmin->id])
            ->post(route('branches.assign-users', $branchA), [
                'user_id' => $foreignUser->id,
                'is_primary' => 1,
            ])
            ->assertSessionHasErrors('user_id');

        $localUser = User::factory()->create(['company_id' => $companyA->id]);
        $localUser->assignRole('Booking Officer');

        $this->actingAs($superAdmin)
            ->withSession(['2fa_verified_user_id' => $superAdmin->id])
            ->post(route('branches.assign-users', $branchA), [
                'user_id' => $localUser->id,
                'is_primary' => 1,
                'can_access_financials' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('branch_users', [
            'branch_id' => $branchA->id,
            'user_id' => $localUser->id,
            'is_primary' => 1,
            'can_access_financials' => 1,
        ]);
    }
}
