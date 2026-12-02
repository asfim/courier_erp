<?php

namespace App\Modules\Integration\Http\Middleware;

use App\Modules\Integration\Models\MerchantApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMerchantApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $hasKeyHeader = $request->hasHeader('X-API-Key') || $request->hasHeader('X-API-Secret');

        // Option 1: Sanctum Bearer Token (only when explicit X-API-Key headers are not supplied)
        if (! $hasKeyHeader && ($user = Auth::guard('sanctum')->user())) {
            if (! $user->isActive()) {
                return response()->json(['message' => 'Account is inactive.'], 403);
            }

            $request->setUserResolver(fn () => $user);
            if ($user->hasRole('Merchant') && $user->merchant) {
                $request->attributes->set('api_merchant', $user->merchant);
            }

            return $next($request);
        }

        // Option 2: Merchant X-API-Key + X-API-Secret Headers
        $apiKey = trim((string) $request->header('X-API-Key', ''));
        $apiSecret = trim((string) $request->header('X-API-Secret', ''));

        if ($apiKey === '' || $apiSecret === '') {
            return response()->json(['message' => 'Unauthenticated. Provide Bearer token or X-API-Key & X-API-Secret.'], 401);
        }

        $keyRecord = MerchantApiKey::query()
            ->with(['merchant.user'])
            ->where('api_key', $apiKey)
            ->where('is_active', true)
            ->first();

        if (! $keyRecord || ! Hash::check($apiSecret, $keyRecord->secret_hash)) {
            return response()->json(['message' => 'Invalid API Key or API Secret.'], 401);
        }

        $merchant = $keyRecord->merchant;
        if (! $merchant || $merchant->status !== 'active' || ! $merchant->user || ! $merchant->user->isActive()) {
            return response()->json(['message' => 'Merchant account is inactive or unapproved.'], 403);
        }

        $keyRecord->update(['last_used_at' => now()]);
        $request->attributes->set('api_merchant', $merchant);
        $request->setUserResolver(fn () => $merchant->user);

        return $next($request);
    }
}
