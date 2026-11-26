<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Middleware\EnsureCashierOrOwner;
use App\Http\Middleware\EnsureOwner;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'webhooks/midtrans',
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'role.owner' => EnsureOwner::class,
            'role.cashier_or_owner' => EnsureCashierOrOwner::class,
        ]);

        $middleware->redirectUsersTo(
            fn (Request $request): string => AuthenticatedSessionController::resolveEntryPath($request)
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
