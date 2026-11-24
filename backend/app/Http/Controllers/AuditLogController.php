<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditLogController extends Controller
{
    use RespondsWithJson;

    /**
     * The audit trail, newest first. after_id continues from the last entry of the previous page.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, [
            'actor_user_id' => 'id', 'auditable_type' => 'text', 'auditable_id' => 'text', 'action' => 'text', 'from' => 'date', 'to' => 'date',
        ]);
        $query = DB::table('public.audit_logs');
        foreach (['auditable_type', 'auditable_id', 'action'] as $column) {
            if ($filters[$column] !== null) {
                $query->where($column, $filters[$column]);
            }
        }
        if ($filters['actor_user_id'] !== null) {
            $query->where('actor_user_id', (int) $filters['actor_user_id']);
        }
        if ($filters['from'] !== null) {
            $query->where('created_at', '>=', $filters['from']);
        }
        if ($filters['to'] !== null) {
            $query->whereRaw('created_at < (?::date + 1)', [$filters['to']]);
        }
        Keyset::apply($query, $filters['after_id'], 'public.audit_logs', ['id' => 'desc']);

        return $this->page($query->get(), fn (object $row): array => [
            'id' => (string) $row->id,
            'actor_user_id' => $row->actor_user_id === null ? null : (string) $row->actor_user_id,
            'action' => $row->action,
            'auditable_type' => $row->auditable_type,
            'auditable_id' => $row->auditable_id,
            'old_values' => $row->old_values === null ? null : json_decode($row->old_values, true),
            'new_values' => $row->new_values === null ? null : json_decode($row->new_values, true),
            'request' => $row->request,
            'ip_address' => $row->ip_address,
            'user_agent' => $row->user_agent,
            'created_at' => $row->created_at,
        ]);
    }
}
