<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_unless($user && in_array($user->role, $roles, true), 403, 'You do not have permission to access this area.');
        if ($user->isDriver()) {
            abort_unless($user->driverProfile?->active, 403, 'This driver account is inactive. Contact Rosewell dispatch.');
        }
        return $next($request);
    }
}
