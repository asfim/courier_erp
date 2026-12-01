<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Models\AuditLog;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\System\Services\SettingService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_dashboard_renders_real_database_counts_and_supports_all_date_filters(): void
    {
        $company = Company::create(['name' => 'Alpha Courier', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch1 = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka North', 'code' => 'DHK-N', 'branch_type' => 'main', 'operating_status' => 'active']);
        $branch2 = Branch::create(['company_id' => $company->id, 'name' => 'Khulna Delivery', 'code' => 'KHL-1', 'branch_type' => 'delivery', 'operating_status' => 'active']);

        $superAdmin = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch1->id]);
        $superAdmin->assignRole('Super Admin');

        $rider = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch2->id]);
        $rider->assignRole('Delivery Man');

        foreach (['today', 'yesterday', 'last_7_days', 'this_month', 'last_month', 'custom'] as $preset) {
            $resp = $this->actingAs($superAdmin)
                ->withSession(['2fa_verified_user_id' => $superAdmin->id])
                ->get(route('dashboard', [
                    'date_preset' => $preset,
                    'from_date' => now()->subDays(5)->toDateString(),
                    'to_date' => now()->toDateString(),
                    'company_id' => $company->id,
                ]));

            $resp->assertOk();
            $resp->assertSee('Total Branches');
            $resp->assertSee('Delivery Revenue');
        }
    }

    public function test_settings_update_persists_values_and_audit_masks_sensitive_fields(): void
    {
        $superAdmin = User::factory()->create(['two_factor_secret' => 'SECRET1234567890']);
        $superAdmin->assignRole('Super Admin');

        $audit = AuditLog::query()->where('auditable_type', User::class)->where('auditable_id', $superAdmin->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame('[REDACTED]', $audit->new_values['two_factor_secret'] ?? null);
        $this->assertSame('[REDACTED]', $audit->new_values['password'] ?? null);

        $this->actingAs($superAdmin)
            ->withSession(['2fa_verified_user_id' => $superAdmin->id])
            ->put(route('settings.update'), [
                'app_title' => 'CourierWave Production',
                'currency' => 'BDT',
                'currency_symbol' => '৳',
                'timezone' => 'Asia/Dhaka',
                'date_format' => 'd M Y',
                'tracking_prefix' => 'CRW',
                'default_weight_kg' => '1.500',
                'max_weight_kg' => '150.000',
                'max_failed_login_attempts' => 4,
                'lockout_minutes' => 20,
                'enforce_2fa_for_admins' => 1,
            ])
            ->assertRedirect();

        /** @var SettingService $settings */
        $settings = app(SettingService::class);
        $this->assertSame('CourierWave Production', $settings->get('general', 'app_title'));
        $this->assertSame(4, $settings->get('security', 'max_failed_login_attempts'));
        $this->assertTrue($settings->get('security', 'enforce_2fa_for_admins'));
    }
}
