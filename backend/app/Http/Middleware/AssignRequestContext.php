<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every API request an id and records who made it and which records it touched. Laravel attaches this context
 * to every log entry written during the request, so a failure in production can be traced from the X-Request-Id the
 * client saw to the exact user, route and records involved.
 */
final class AssignRequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->headers->get('X-Request-Id', '');
        $requestId = preg_match('/\A[A-Za-z0-9-]{8,64}\z/', $incoming) === 1 ? $incoming : (string) Str::uuid();

        Context::add('request_id', $requestId);
        Context::add('route', $request->route()?->getName() ?? $request->route()?->uri());
        Context::add('user_id', $request->user('web')?->getAuthIdentifier());
        foreach ($request->route()?->parameters() ?? [] as $name => $value) {
            // Only identifiers are recorded. Bound models contribute their key, never their attributes.
            Context::add($name.'_id', $value instanceof Model ? $value->getKey() : (is_scalar($value) ? $value : null));
        }

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
