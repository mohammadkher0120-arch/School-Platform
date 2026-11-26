<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bounds how long a state-changing request waits for a lock another transaction holds.
 *
 * Without a bound, a request behind a long or stuck transaction waits as long as that transaction lives. With one, it
 * waits briefly, which absorbs the short overlaps of normal traffic and background maintenance, and then fails with
 * SQLSTATE 55P03, which the exception handler answers as 409 so the client can retry. Statements that use NOWAIT keep
 * failing at once, and a transaction that sets its own lock_timeout with SET LOCAL overrides this one.
 */
class BoundLockWaits
{
    public function handle(Request $request, Closure $next): Response
    {
        $timeout = (string) config('institute.lock_timeout');
        if ($request->isMethodSafe() || preg_match('/\A[0-9]{1,6}(?:ms|s|min)\z/', $timeout) !== 1) {
            return $next($request);
        }

        $previous = (string) DB::selectOne('show lock_timeout')->lock_timeout;
        DB::statement("set lock_timeout = '{$timeout}'");
        try {
            return $next($request);
        } finally {
            try {
                DB::statement("set lock_timeout = '{$previous}'");
            } catch (\Throwable) {
                // A connection that is already broken carries nothing into another request.
            }
        }
    }
}
