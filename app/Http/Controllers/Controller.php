<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    protected function safeRedirect(Request $request, string $fallbackUrl): RedirectResponse
    {
        $target = trim((string) $request->input('redirect_to', ''));
        if ($target !== '') {
            if (str_starts_with($target, '/') && ! str_starts_with($target, '//')) {
                return redirect($target);
            }

            $parsed = parse_url($target);
            if (
                is_array($parsed)
                && in_array(strtolower((string) ($parsed['scheme'] ?? '')), ['http', 'https'], true)
                && strtolower((string) ($parsed['host'] ?? '')) === strtolower($request->getHost())
            ) {
                return redirect($target);
            }
        }

        return redirect($fallbackUrl);
    }
}
