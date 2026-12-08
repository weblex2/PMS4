<?php

use App\Http\Middleware\LogTokenAccess;
use App\Http\Middleware\RestrictApiTransport;
use App\Http\Middleware\SetLocale;
use App\Support\Api\ApiErrors;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: ['192.168.178.11']);
        $middleware->redirectGuestsTo('/admin/login');
        // Global und nach TrustProxies, damit secure() und ip() den Proxy berücksichtigen.
        $middleware->append(RestrictApiTransport::class);
        // ThrottleRequests wird sonst direkt hinter auth sortiert: abgewiesene Aufrufe (429) fehlten im Log.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: LogTokenAccess::class);
        // Fehlermeldungen (auch 429) in der Sprache des Benutzers.
        $middleware->prependToPriorityList(before: LogTokenAccess::class, prepend: SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'mcp', 'mcp/*') || $request->expectsJson(),
        );
        $exceptions->render(
            fn (Throwable $e, Request $request) => $request->is('api/*', 'mcp', 'mcp/*') ? ApiErrors::render($e) : null,
        );
    })->create();
