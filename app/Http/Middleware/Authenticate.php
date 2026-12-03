<?php
namespace App\Http\Middleware;

use App\Services\Auth\StealthAdminLoginService;
use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    protected function redirectTo($request)
    {
        if (StealthAdminLoginService::isEnabled() && ($request->is('admin') || $request->is('admin/*'))) {
            abort(404);
        }

        if (! $request->expectsJson()) {
            return route('login');
        }
    }
}
