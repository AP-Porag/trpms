<?php

use App\Http\Middleware\CheckUserStatus;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            CheckUserStatus::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API callers always get JSON, never a redirect or an HTML page
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        // Intake endpoints never show internal details, even with APP_DEBUG=true.
        // The real error still goes to the log. Validation keeps its normal 422 answer.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/intake/*') || $e instanceof ValidationException) {
                return null;
            }

            $isHttpError = $e instanceof HttpExceptionInterface;
            $status = $isHttpError ? $e->getStatusCode() : 500;

            return response()->json(
                ['ok' => false, 'message' => Response::$statusTexts[$status] ?? 'Error'],
                $status,
                $isHttpError ? $e->getHeaders() : [],
            );
        });
    })->create();
