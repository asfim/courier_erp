<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\UserInvitation;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthenticationAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_user_can_login_and_login_history_is_recorded(): void
    {
        $company = Company::create(['name' => 'Alpha Express', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Hub', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'primary_branch_id' => $branch->id,
            'email' => 'ops@alpha.test',
            'password' => Hash::make('Secret@123'),
        ]);
        $user->assignRole('Operations Manager');

        $response = $this->post(route('login.attempt'), [
            'email' => 'ops@alpha.test',
            'password' => 'Secret@123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'email' => 'ops@alpha.test',
            'status' => 'success',
        ]);
    }

    public function test_failed_login_attempts_lock_account_and_block_valid_password(): void
    {
        $user = User::factory()->create([
            'email' => 'locktest@alpha.test',
            'password' => Hash::make('Secret@123'),
        ]);
        $user->assignRole('Super Admin');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.attempt'), [
                'email' => 'locktest@alpha.test',
                'password' => 'WrongPassword1',
            ])->assertSessionHasErrors('email');
        }

        $user->refresh();
        $this->assertTrue($user->isLocked());
        $this->assertSame(5, $user->failed_login_attempts);

        $this->post(route('login.attempt'), [
            'email' => 'locktest@alpha.test',
            'password' => 'Secret@123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertTrue(LoginHistory::query()->where('email', 'locktest@alpha.test')->where('status', 'locked')->exists());
    }

    public function test_two_factor_challenge_blocks_dashboard_until_verified_with_totp_or_recovery_code(): void
    {
        $twoFactor = app(TwoFactorService::class);
        $secret = $twoFactor->generateSecret();
        $recovery = $twoFactor->generateRecoveryCodes(2);

        $user = User::factory()->create([
            'email' => '2fa@alpha.test',
            'password' => Hash::make('Secret@123'),
            'two_factor_enabled' => true,
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $recovery['hashed'],
            'two_factor_confirmed_at' => now(),
        ]);
        $user->assignRole('Super Admin');

        $this->post(route('login.attempt'), [
            'email' => '2fa@alpha.test',
            'password' => 'Secret@123',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->get(route('dashboard'))->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->post(route('two-factor.verify'), ['code' => $recovery['plain'][0]])
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertOk();

        $user->refresh();
        $this->assertCount(1, $user->two_factor_recovery_codes);
    }

    public function test_employee_invitation_onboarding_sets_password_and_allows_login(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        $invited = User::factory()->create([
            'email' => 'newhire@alpha.test',
            'password' => Hash::make(Str::random(32)),
            'force_password_change' => true,
            'invited_by' => $admin->id,
        ]);
        $invited->assignRole('Booking Officer');

        $plainToken = Str::random(48);
        UserInvitation::create([
            'user_id' => $invited->id,
            'token_hash' => hash('sha256', $plainToken),
            'invited_by' => $admin->id,
            'expires_at' => now()->addHours(48),
        ]);

        $this->get(route('invitation.accept', $plainToken))->assertOk();

        $this->post(route('invitation.complete', $plainToken), [
            'password' => 'NewStrong123',
            'password_confirmation' => 'NewStrong123',
        ])->assertRedirect(route('login'));

        $this->post(route('login.attempt'), [
            'email' => 'newhire@alpha.test',
            'password' => 'NewStrong123',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_sanctum_api_auth_flow_and_health_endpoint(): void
    {
        $user = User::factory()->create([
            'email' => 'api@alpha.test',
            'password' => Hash::make('ApiSecret123'),
        ]);
        $user->assignRole('Super Admin');

        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'ok');

        $loginResp = $this->postJson('/api/v1/auth/login', [
            'email' => 'api@alpha.test',
            'password' => 'ApiSecret123',
        ])->assertOk()->assertJsonStructure(['token', 'token_type', 'user']);

        $token = $loginResp->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('email', 'api@alpha.test');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();
    }
}
