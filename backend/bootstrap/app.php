<?php

declare(strict_types=1);

use App\Exceptions\ApiException;
use App\Http\Middleware\AssignRequestContext;
use App\Support\ConstraintConflicts;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/*
| Every API error answers with the same envelope: {"message": "...", "error_code": "..."}, plus "errors" for
| validation failures. error_code is stable and machine-readable; message is written for people.
*/
$envelope = static function (string $message, string $code, int $status, array $extra = [], array $headers = []): JsonResponse {
    return response()->json(['message' => $message, 'error_code' => $code] + $extra, $status, $headers + ['Cache-Control' => 'no-store, private']);
};

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['web', AssignRequestContext::class])->prefix('api')->group(__DIR__.'/../routes/api.php');

            // The built frontend (public/spa.html, added by the Docker image) answers every other page address, so a
            // reload or a direct link to /groups/1 opens the app. No session starts for it; API and file addresses
            // that match nothing stay 404.
            Route::fallback(function (Request $request) {
                $app = public_path('spa.html');
                abort_if($request->is('api/*', 'storage/*', 'up') || ! is_file($app), 404);

                return response()->file($app, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-cache']);
            });
        },
    )
    ->withCommands([__DIR__.'/../app/Console/Commands'])
    ->withMiddleware(function (Middleware $middleware): void {
        // The platform has no HTML login page. Guests always receive a 401 response.
        $middleware->redirectGuestsTo(fn () => null);

        // Behind a load balancer (Render) the request arrives over HTTP from the proxy; trusting its forwarded headers
        // makes the app see https, so secure cookies and absolute URLs are right. Set TRUSTED_PROXIES=* only where the
        // proxy is the sole way in; unset (local development), no forwarded header is trusted.
        $trusted = env('TRUSTED_PROXIES');
        if (is_string($trusted) && trim($trusted) !== '') {
            $middleware->trustProxies(at: trim($trusted) === '*' ? '*' : array_map('trim', explode(',', $trusted)));
        }
    })
    ->withExceptions(function (Exceptions $exceptions) use ($envelope): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('api/*') || $request->expectsJson());

        // Business-rule rejections describe the request, not a fault of the system.
        $exceptions->dontReport([ApiException::class]);

        // A violated constraint that a service did not catch first: a race between two requests, answered as 409.
        $exceptions->render(function (Throwable $exception, Request $request) use ($envelope): ?JsonResponse {
            if (! $request->is('api/*') || ($database = ConstraintConflicts::pdo($exception)) === null) {
                return null;
            }
            if (($conflict = ConstraintConflicts::match($database)) !== null) {
                return $envelope($conflict[1], $conflict[0], 409);
            }

            return match (true) {
                in_array(ConstraintConflicts::state($database), ConstraintConflicts::CONTENTION_STATES, true) => $envelope('The request conflicts with another change. Try again.', 'concurrent_update', 409),
                in_array(ConstraintConflicts::state($database), ConstraintConflicts::REFERENCE_STATES, true) => $envelope('The record is still in use and cannot be changed that way.', 'resource_in_use', 409),
                default => null,
            };
        });

        $exceptions->render(function (ValidationException $exception, Request $request) use ($envelope): ?JsonResponse {
            return $request->is('api/*')
                ? $envelope($exception->getMessage(), 'validation_failed', $exception->status, ['errors' => $exception->errors()])
                : null;
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) use ($envelope): ?JsonResponse {
            return $request->is('api/*') ? $envelope('Unauthenticated.', 'unauthenticated', 401) : null;
        });

        // The last resort for every API route: HTTP errors keep their status and gain a stable code, and anything
        // unexpected is a 500 whose details stay in the log, never in the response.
        $exceptions->render(function (Throwable $exception, Request $request) use ($envelope): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }
            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            $code = match ($status) {
                403 => 'forbidden',
                404 => 'not_found',
                405 => 'method_not_allowed',
                415 => 'unsupported_media_type',
                419 => 'csrf_token_mismatch',
                429 => 'too_many_requests',
                default => $status >= 500 ? 'server_error' : 'http_'.$status,
            };
            $message = match ($status) {
                // Policies write their own denial messages; Laravel's default is used otherwise.
                403 => $exception->getMessage() !== '' ? $exception->getMessage() : 'This action is unauthorized.',
                404 => 'The requested resource was not found.',
                415 => 'Content-Type must be application/json.',
                419 => 'CSRF token mismatch.',
                default => $status >= 500 ? 'The service is temporarily unavailable.' : (Response::$statusTexts[$status] ?? 'Request failed.'),
            };

            return $envelope($message, $code, $status, [], $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []);
        });
    })->create();
