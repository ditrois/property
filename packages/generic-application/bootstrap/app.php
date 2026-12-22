<?php

use App\Http\Middleware\PauseMediaWrites;
use App\Http\Middleware\RedirectLegacyPropertySlug;
use App\Http\Middleware\SetActiveMenu;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withCommands(require __DIR__.'/../app/Support/runtime-commands.php')
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(PauseMediaWrites::class);
        $middleware->web(prepend: [RedirectLegacyPropertySlug::class], append: [
            SetActiveMenu::class,
        ]);

        // This app has no public-facing user login — staff sign in through
        // the Filament admin panel at /dashboard/login. When the framework's
        // default `auth` middleware needs to send a guest somewhere, point
        // it at the Filament login URL instead of the (non-existent) `login`
        // named route.
        $middleware->redirectGuestsTo(function () {
            return Route::has('filament.dashboard.auth.login')
                ? route('filament.dashboard.auth.login')
                : url('/dashboard/login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
