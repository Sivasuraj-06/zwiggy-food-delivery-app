<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureVerifiedEmail;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RecordMetrics;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiErrors;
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
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role' => EnsureRole::class,
            'verified.api' => EnsureVerifiedEmail::class,
        ]);

        $middleware->api(
            prepend: [AssignRequestId::class, ForceJsonResponse::class],
            append: [SecurityHeaders::class, RecordMetrics::class],
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(ApiException::class);

        // One consistent JSON error envelope for every /api/* failure.
        $exceptions->render(
            fn (Throwable $e, Request $request) => $request->is('api/*') ? ApiErrors::render($e) : null
        );
    })->create();
