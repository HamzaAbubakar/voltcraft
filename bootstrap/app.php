<?php

use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsurePageAccess;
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
        $middleware->alias([
            'admin' => EnsureAdministrator::class,
            'developer' => EnsureDeveloper::class,
            'page.access' => EnsurePageAccess::class,
        ]);

        $middleware->convertEmptyStringsToNull(except: [
            fn (Request $request): bool => $request->is('dev/db-manager*'),
        ]);

        $middleware->trimStrings(except: [
            fn (Request $request): bool => $request->is('dev/db-manager*'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
