<?php

namespace App\Services\Audit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tells the database who is acting. The row-change audit triggers read this JSON from the app.audit_context
 * setting, which lives on the connection for exactly one request.
 */
class AuditContext
{
    /**
     * @return array{actor: int|null, ip: string|null, user_agent: string|null, request: string|null}
     */
    public static function describe(Request $request): array
    {
        $actor = $request->user('web')?->getAuthIdentifier();
        $agent = $request->userAgent();

        return [
            'actor' => $actor === null ? null : (int) $actor,
            'ip' => $request->ip(),
            'user_agent' => $agent === null ? null : mb_substr($agent, 0, 500),
            'request' => mb_substr($request->method().' '.($request->route()?->uri() ?? $request->path()), 0, 255),
        ];
    }

    public static function set(Request $request): void
    {
        DB::select("select set_config('app.audit_context', ?, false)", [json_encode(self::describe($request), JSON_THROW_ON_ERROR)]);
    }

    /**
     * Clearing is best effort: a connection that is already broken cannot carry the context into another request.
     */
    public static function clear(): void
    {
        try {
            DB::select("select set_config('app.audit_context', '', false)");
        } catch (Throwable) {
        }
    }
}
