<?php

use App\Http\Middleware\EnsureSubscribed;
use App\Http\Middleware\EnsureValidAgencyFfc;
use App\Http\Middleware\EnsureValidFfc;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventPageCaching;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            PreventPageCaching::class,
        ]);
        $middleware->alias([
            'ffc'        => EnsureValidFfc::class,
            'agency_ffc' => EnsureValidAgencyFfc::class,
            'subscribed' => EnsureSubscribed::class,
            'active.api' => \App\Http\Middleware\EnsureApiUserActive::class,
            'agency_admin' => \App\Http\Middleware\EnsureAgencyAdmin::class,
            'owner_portal' => \App\Http\Middleware\EnsureOwnerPortal::class,
        ]);
        // Paystack signs its webhooks via HMAC — CSRF cookie isn't applicable.
        $middleware->validateCsrfTokens(except: [
            'webhooks/paystack',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
