<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Render puts a proxy in front of the app. Trust its X-Forwarded-For header so $request->ip()
        // (used by rate limiting) is the visitor's address, not the proxy's shared one.
        $middleware->trustProxies(at: '*');
        // Short name for routes/api.php: ->middleware('seller').
        $middleware->alias(['seller' => \App\Http\Middleware\EnsureSeller::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
