<?php

use App\Modules\Iam\Http\Middleware\EnsureActiveUser;
use App\Modules\Iam\Http\Middleware\EnsureMfaVerified;
use App\Modules\Iam\Http\Middleware\RequirePermission;
use App\Modules\Shared\Http\Middleware\AttachCorrelationId;
use App\Modules\Shared\Http\ProblemDetails;
use App\Modules\Tenancy\Http\Middleware\ResolveTenantContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AttachCorrelationId::class);
        $middleware->alias([
            'active.user' => EnsureActiveUser::class,
            'mfa.verified' => EnsureMfaVerified::class,
            'tenant.context' => ResolveTenantContext::class,
            'permission' => RequirePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ProblemDetails::response(
                    $request,
                    401,
                    'Unauthenticated',
                    'Authentication is required to access this endpoint.',
                    'unauthenticated',
                );
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ProblemDetails::response(
                    $request,
                    422,
                    'Validation Failed',
                    'One or more submitted fields are invalid.',
                    'validation-failed',
                    $e->errors(),
                );
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ProblemDetails::response(
                    $request,
                    404,
                    'Resource Not Found',
                    'The requested resource does not exist within your authorised scope.',
                    'not-found',
                );
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return ProblemDetails::response(
                    $request,
                    429,
                    'Too Many Requests',
                    'Rate limit exceeded. Please wait before retrying.',
                    'rate-limited',
                );
            }
        });
    })->create();
