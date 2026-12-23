<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureEmailIsConfirmed;
use App\Http\Middleware\EnsureFeatureAvailable;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$isAdminArea = fn (Request $request) => $request->is('admin', 'admin/*');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')
                ->prefix('admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) use ($isAdminArea): void {
        // HTTPS redirect and browser security headers on every response.
        $middleware->prepend(SecurityHeaders::class);

        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'email.confirmed' => EnsureEmailIsConfirmed::class,
            'feature' => EnsureFeatureAvailable::class,
        ]);

        // Not logged in: send to the login page of the panel that was asked for.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $isAdminArea($request) ? route('admin.login') : route('login')
        );

        // Already logged in and opening a login page: send to that panel's dashboard.
        $middleware->redirectUsersTo(
            fn (Request $request) => $isAdminArea($request) ? route('admin.dashboard') : route('dashboard')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
