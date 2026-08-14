<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! auth()->user()?->hasPermission($permission)) {
            abort(403, __('You do not have permission to access this page.'));
        }

        return $next($request);
    }
}
