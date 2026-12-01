<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureForcePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user
            && $user->force_password_change
            && ! $request->routeIs('profile.password*', 'profile.edit', 'logout', 'two-factor.challenge*')
        ) {
            return redirect()->route('profile.edit')
                ->with('warning', 'You must change your temporary password before accessing other modules.');
        }

        return $next($request);
    }
}
