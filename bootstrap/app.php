<?php

use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // The admin's redirects and the dead-link log (SEO, Redirects). Global,
        // so it also sees addresses no route answers.
        $middleware->append(\App\Domains\Seo\Http\Middleware\ApplyRedirects::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Render every uncaught exception on an API request through the shared
        // JSON envelope (docs/API.md). Non-API requests keep Laravel's defaults.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return match (true) {
                $e instanceof ValidationException => ApiResponse::error(
                    'VALIDATION_ERROR',
                    $e->getMessage(),
                    $e->errors(),
                    422,
                ),
                $e instanceof AuthenticationException => ApiResponse::error(
                    'UNAUTHENTICATED',
                    'Unauthenticated.',
                    status: 401,
                ),
                $e instanceof AuthorizationException => ApiResponse::error(
                    'FORBIDDEN',
                    $e->getMessage() ?: 'This action is unauthorized.',
                    status: 403,
                ),
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ApiResponse::error(
                    'NOT_FOUND',
                    'Resource not found.',
                    status: 404,
                ),
                $e instanceof HttpExceptionInterface => ApiResponse::error(
                    'HTTP_ERROR',
                    $e->getMessage() ?: 'Request could not be completed.',
                    status: $e->getStatusCode(),
                ),
                default => ApiResponse::error(
                    'SERVER_ERROR',
                    config('app.debug') ? $e->getMessage() : 'Server error.',
                    config('app.debug') ? ['exception' => $e::class] : null,
                    500,
                ),
            };
        });
    })->create();
