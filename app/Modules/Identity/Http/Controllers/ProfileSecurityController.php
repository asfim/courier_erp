<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileSecurityController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
    ) {}

    public function edit(Request $request): View
    {
        $user = $request->user()->load(['company', 'primaryBranch', 'department', 'roles']);

        $activeSessions = DB::table('sessions')
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get()
            ->map(function ($session) use ($request) {
                $session->is_current = $session->id === $request->session()->getId();

                return $session;
            });

        $recentLogins = LoginHistory::query()
            ->where('user_id', $user->id)
            ->latest('logged_in_at')
            ->limit(15)
            ->get();

        $pendingSecret = $request->session()->get('pending_2fa_secret');
        $pendingUri = $pendingSecret ? $this->twoFactor->getProvisioningUri($user, $pendingSecret) : null;

        return view('modules.identity.profile.edit', compact(
            'user',
            'activeSessions',
            'recentLogins',
            'pendingSecret',
            'pendingUri',
        ));
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user->update($validated);

        return back()->with('success', 'Profile information updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $user->update([
            'password' => Hash::make($request->string('password')->toString()),
            'force_password_change' => false,
        ]);

        AuditLogger::log('password_changed', 'users', $user, null, null, 'User updated password');

        return back()->with('success', 'Password changed successfully.');
    }

    public function initiateTwoFactor(Request $request): RedirectResponse
    {
        $secret = $this->twoFactor->generateSecret();
        $request->session()->put('pending_2fa_secret', $secret);

        return back()->with('info', 'Add the secret key to your authenticator app and enter the 6-digit verification code below.');
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $secret = (string) $request->session()->get('pending_2fa_secret');
        if ($secret === '' || ! $this->twoFactor->verifyCode($secret, $request->string('code')->toString())) {
            return back()->withErrors(['code' => 'Invalid 6-digit authenticator code. Please try again.']);
        }

        $user = $request->user();
        $recovery = $this->twoFactor->generateRecoveryCodes();

        $user->two_factor_secret = $secret;
        $user->two_factor_recovery_codes = $recovery['hashed'];
        $user->two_factor_enabled = true;
        $user->two_factor_confirmed_at = now();
        $user->save();

        $request->session()->forget('pending_2fa_secret');
        $request->session()->put('2fa_verified_user_id', $user->id);

        AuditLogger::log('2fa_enabled', 'users', $user, null, ['two_factor_enabled' => true], 'Two-factor authentication enabled');

        return back()
            ->with('success', 'Two-factor authentication enabled. Save your recovery codes securely now.')
            ->with('new_recovery_codes', $recovery['plain']);
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        $user->two_factor_enabled = false;
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
        $user->save();

        $request->session()->forget('pending_2fa_secret');
        AuditLogger::log('2fa_disabled', 'users', $user, null, ['two_factor_enabled' => false], 'Two-factor authentication disabled');

        return back()->with('success', 'Two-factor authentication has been disabled.');
    }

    public function revokeSession(Request $request, string $sessionId): RedirectResponse
    {
        $user = $request->user();
        if ($sessionId === $request->session()->getId()) {
            return back()->withErrors(['session' => 'You cannot revoke your active current session from here; use Sign Out instead.']);
        }

        DB::table('sessions')
            ->where('id', $sessionId)
            ->where('user_id', $user->id)
            ->delete();

        AuditLogger::log('session_revoked', 'users', $user, null, ['session_id' => $sessionId], 'User revoked an active session');

        return back()->with('success', 'Session terminated successfully.');
    }
}
