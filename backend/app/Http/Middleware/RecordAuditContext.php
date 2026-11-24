<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Names the acting user, address and route to the database for every state-changing request, so the audit
 * triggers can attribute the rows the request changes.
 */
class RecordAuditContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        AuditContext::set($request);
        try {
            return $next($request);
        } finally {
            AuditContext::clear();
        }
    }
}
