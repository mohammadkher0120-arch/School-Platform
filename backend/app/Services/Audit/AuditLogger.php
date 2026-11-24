<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;

/**
 * Records an event that no row change shows, such as an export or a password change.
 * Row changes in the audited tables are written by the database itself.
 */
class AuditLogger
{
    private const SECRET_KEY = '/pass(word)?|token|secret|hash/i';

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function record(string $action, string $type, int|string|null $id = null, ?array $old = null, ?array $new = null): void
    {
        $context = request() === null ? [] : AuditContext::describe(request());
        DB::table('public.audit_logs')->insert([
            'actor_user_id' => $context['actor'] ?? null,
            'action' => $action,
            'auditable_type' => $type,
            'auditable_id' => $id === null ? null : (string) $id,
            'old_values' => $old === null ? null : json_encode($this->redact($old), JSON_THROW_ON_ERROR),
            'new_values' => $new === null ? null : json_encode($this->redact($new), JSON_THROW_ON_ERROR),
            'request' => $context['request'] ?? null,
            'ip_address' => $context['ip'] ?? null,
            'user_agent' => $context['user_agent'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key) === 1) {
                $values[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $values[$key] = $this->redact($value);
            }
        }

        return $values;
    }
}
