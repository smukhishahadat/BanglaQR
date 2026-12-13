<?php

use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\RequireApiScope;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\VerifyPspSignature;
use App\Support\ApiError;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'psp.signature' => VerifyPspSignature::class,
            'partner.auth' => AuthenticateApiClient::class,
            'partner.scope' => RequireApiScope::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The partner API always answers in its own JSON error shape.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/partner/*')) {
                return null;
            }

            return match (true) {
                $e instanceof ValidationException => ApiError::response('validation_failed', 'The request is invalid.', 422, $e->errors()),
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ApiError::response('not_found', 'Resource not found.', 404),
                $e instanceof MethodNotAllowedHttpException => ApiError::response('method_not_allowed', 'Method not allowed.', 405),
                $e instanceof HttpExceptionInterface => ApiError::response('http_error', $e->getMessage() ?: 'Request failed.', $e->getStatusCode()),
                default => null,
            };
        });
    })->create();
