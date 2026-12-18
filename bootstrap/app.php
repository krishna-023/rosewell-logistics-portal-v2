<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\EnsureRole;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Render terminates TLS at its proxy. Trust the forwarded scheme so Laravel
        // generates secure form actions, asset URLs and redirects.
        $middleware->trustProxies(at: '*');

        // Drivers and dispatch staff use separate login pages.
        $middleware->redirectGuestsTo(function (Request $request) {
            return $request->is('driver', 'driver/*')
                ? route('driver.login')
                : route('dispatch.login');
        });
        $middleware->alias(['role' => EnsureRole::class]);
        $middleware->redirectUsersTo(function (Request $request) {
            return $request->user()?->isDriver()
                ? route('driver.dashboard')
                : route('dispatch.index');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Keep framework defaults; production errors are logged, not displayed.
    })
    ->create();
