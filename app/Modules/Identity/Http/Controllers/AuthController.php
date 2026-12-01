<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\UserInvitation;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\System\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly SettingService $settings,
    ) {}

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('modules.identity.auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $email = strtolower(trim($request->string('email')->toString()));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->recordLoginHistory(null, $email, 'failed', 'Invalid credentials', $request);

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Invalid email address or password.']);
        }

        if ($user->isLocked()) {
            $this->recordLoginHistory($user->id, $email, 'locked', 'Account temporarily locked', $request);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Account is locked due to multiple failed login attempts. Try again later or contact support.']);
        }

        if (! $user->isActive()) {
            $this->recordLoginHistory($user->id, $email, 'failed', 'Account status: '.$user->status, $request);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Your account is not active. Please contact an administrator.']);
        }

        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            $maxAttempts = max(3, (int) $this->settings->get('security', 'max_failed_login_attempts', config('erp.security.max_failed_login_attempts', 5)));
            $lockoutMinutes = max(5, (int) $this->settings->get('security', 'lockout_minutes', config('erp.security.lockout_minutes', 15)));

            $user->failed_login_attempts = $user->failed_login_attempts + 1;
            $status = 'failed';
            $reason = 'Incorrect password';

            if ($user->failed_login_attempts >= $maxAttempts) {
                $user->locked_until = now()->addMinutes($lockoutMinutes);
                $status = 'locked';
                $reason = "Exceeded {$maxAttempts} failed attempts; locked for {$lockoutMinutes} minutes";
                AuditLogger::log('account_locked', 'users', $user, null, ['locked_until' => $user->locked_until?->toIso8601String()], $reason, $user->id);
            }
            $user->saveQuietly();

            $this->recordLoginHistory($user->id, $email, $status, $reason, $request);

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => $status === 'locked'
                    ? "Too many failed attempts. Account locked for {$lockoutMinutes} minutes."
                    : 'Invalid email address or password.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->failed_login_attempts = 0;
        $user->locked_until = null;
        $user->last_login_at = now();
        $user->last_login_ip = $request->ip();
        $user->saveQuietly();

        if ($user->company_id) {
            $request->session()->put('active_company_id', $user->company_id);
        }
        if ($user->primary_branch_id) {
            $request->session()->put('active_branch_id', $user->primary_branch_id);
        }

        if ($user->two_factor_enabled) {
            $request->session()->forget('2fa_verified_user_id');
            $this->recordLoginHistory($user->id, $email, '2fa_required', null, $request);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->put('2fa_verified_user_id', $user->id);
        $this->recordLoginHistory($user->id, $email, 'success', null, $request);

        return redirect()->intended(route('dashboard'));
    }

    public function showTwoFactorChallenge(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->two_factor_enabled) {
            return redirect()->route('dashboard');
        }

        return view('modules.identity.auth.two-factor-challenge');
    }

    public function verifyTwoFactorChallenge(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $user = $request->user();
        $input = trim($request->string('code')->toString());

        $validTotp = $user->two_factor_secret && $this->twoFactor->verifyCode($user->two_factor_secret, $input);
        $validRecovery = ! $validTotp && $this->twoFactor->consumeRecoveryCode($user, $input);

        if (! $validTotp && ! $validRecovery) {
            $this->recordLoginHistory($user->id, $user->email, '2fa_failed', 'Invalid 2FA or recovery code', $request);

            return back()->withErrors(['code' => 'The provided two-factor authentication or recovery code is invalid.']);
        }

        $request->session()->put('2fa_verified_user_id', $user->id);
        $this->recordLoginHistory($user->id, $user->email, 'success', $validRecovery ? 'Verified via recovery code' : 'Verified via 2FA', $request);

        return redirect()->intended(route('dashboard'))
            ->with('success', $validRecovery ? 'Signed in using a recovery code. Please regenerate recovery codes if running low.' : 'Two-factor verification successful.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $this->recordLoginHistory($user->id, $user->email, 'logout', null, $request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been signed out safely.');
    }

    public function showAcceptInvitation(string $token): View|RedirectResponse
    {
        $invitation = $this->findValidInvitation($token);
        if (! $invitation) {
            return redirect()->route('login')->withErrors(['email' => 'This invitation link is invalid or has expired.']);
        }

        return view('modules.identity.auth.accept-invitation', [
            'token' => $token,
            'invitation' => $invitation,
        ]);
    }

    public function acceptInvitation(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->findValidInvitation($token);
        if (! $invitation) {
            return redirect()->route('login')->withErrors(['email' => 'This invitation link is invalid or has expired.']);
        }

        $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        DB::transaction(function () use ($invitation, $request): void {
            $user = $invitation->user;
            $user->update([
                'password' => Hash::make($request->string('password')->toString()),
                'email_verified_at' => now(),
                'invitation_accepted_at' => now(),
                'force_password_change' => false,
                'status' => 'active',
            ]);

            $invitation->update(['accepted_at' => now()]);
            AuditLogger::log('invitation_accepted', 'users', $user, null, ['accepted_at' => now()->toIso8601String()], 'User completed invitation onboarding', $user->id);
        });

        return redirect()->route('login')->with('success', 'Password configured successfully. You may now sign in.');
    }

    private function findValidInvitation(string $plainToken): ?UserInvitation
    {
        $hash = hash('sha256', $plainToken);
        $invitation = UserInvitation::query()->with('user')->where('token_hash', $hash)->first();

        return ($invitation && $invitation->isValid()) ? $invitation : null;
    }

    private function recordLoginHistory(?int $userId, string $email, string $status, ?string $reason, Request $request): void
    {
        LoginHistory::create([
            'user_id' => $userId,
            'email' => $email,
            'status' => $status,
            'failure_reason' => $reason,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'logged_in_at' => now(),
        ]);
    }
}
