<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventFraming;
use App\Http\Middleware\SetSecurityHeaders;
use App\Http\Middleware\ThrottleConcurrentRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Laravel's health page loads a script from a CDN and isn't in the web group, so nothing would block it.
        then: fn () => Route::getRoutes()->getByAction(HealthCheck::class)?->middleware([PreventFraming::class, SetSecurityHeaders::class]),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Links in emails use the request's host, so a trusted subdomain could receive password reset tokens.
        $middleware->trustHosts(subdomains: false);

        $middleware->authenticateSessions();

        $middleware->alias(['throttle' => ThrottleConcurrentRequests::class]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            PreventFraming::class,
            SetSecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
