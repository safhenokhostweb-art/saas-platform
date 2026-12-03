<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Auth\StealthAdminLoginService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces Stealth Admin Login when enabled:
 *  - /, /login, and /register return 404 directly (never 302 to the secret slug).
 *  - Unauthenticated requests to /admin or /admin/* return 404 directly.
 *  - System endpoints (/api/*, /health/*, /up, /webhooks/*, /sanctum/*, /storage/*) remain untouched.
 */
final class EnforceStealthAdminLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!StealthAdminLoginService::isEnabled()) {
            return $next($request);
        }

        if (StealthAdminLoginService::isSystemPath($request)) {
            return $next($request);
        }

        if ($request->is('/') || $request->is('login') || $request->is('register')) {
            abort(404);
        }

        if (($request->is('admin') || $request->is('admin/*')) && !Auth::check()) {
            abort(404);
        }

        return $next($request);
    }
}
