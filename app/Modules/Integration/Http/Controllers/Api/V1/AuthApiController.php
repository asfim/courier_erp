<?php

namespace App\Modules\Integration\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\LoginHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthApiController extends Controller
{
    public function health(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            $dbHealthy = true;
        } catch (\Throwable) {
            $dbHealthy = false;
        }

        return response()->json([
            'status' => $dbHealthy ? 'ok' : 'degraded',
            'service' => config('app.name'),
            'timezone' => config('app.timezone'),
            'currency' => config('erp.currency'),
            'timestamp' => now()->toIso8601String(),
        ], $dbHealthy ? 200 : 503);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! $user->isActive() || $user->isLocked() || ! Hash::check($validated['password'], $user->password)) {
            LoginHistory::create([
                'user_id' => $user?->id,
                'email' => $email,
                'status' => 'failed',
                'failure_reason' => 'API invalid credentials or inactive/locked user',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'logged_in_at' => now(),
            ]);

            return response()->json(['message' => 'Invalid credentials or account inactive/locked.'], 401);
        }

        $token = $user->createToken($validated['device_name'] ?? 'api-client')->plainTextToken;

        LoginHistory::create([
            'user_id' => $user->id,
            'email' => $email,
            'status' => 'success',
            'failure_reason' => 'Sanctum API token issued',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'logged_in_at' => now(),
        ]);

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'company_id' => $user->company_id,
                'primary_branch_id' => $user->primary_branch_id,
                'roles' => $user->getRoleNames()->values(),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['company:id,name,code', 'primaryBranch:id,name,code']);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'user_type' => $user->user_type,
            'company' => $user->company,
            'primary_branch' => $user->primaryBranch,
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            'accessible_branch_ids' => $user->accessibleBranchIds(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Token revoked successfully.']);
    }
}
