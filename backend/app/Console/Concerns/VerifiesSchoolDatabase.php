<?php

namespace App\Console\Concerns;

use Illuminate\Database\Connection;

trait VerifiesSchoolDatabase
{
    private function isExpectedConfiguration(mixed $config, mixed $expectedDatabase): bool
    {
        if (! is_array($config) || ! is_string($expectedDatabase) || ! preg_match('/\A[A-Za-z0-9_-]{1,63}\z/', $expectedDatabase)) {
            return false;
        }

        $host = $config['host'] ?? null;

        return config('database.default') === 'pgsql'
            && ($config['driver'] ?? null) === 'pgsql'
            && ($config['database'] ?? null) === $expectedDatabase
            && in_array($config['port'] ?? null, [5432, '5432'], true)
            && is_string($host)
            && (filter_var($host, FILTER_VALIDATE_IP) !== false || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false)
            && is_string($config['username'] ?? null) && $config['username'] !== ''
            && ($config['search_path'] ?? null) === 'public'
            && ($config['prefix'] ?? '') === ''
            && in_array($config['url'] ?? null, [null, ''], true)
            && ! isset($config['read']) && ! isset($config['write'])
            && ! isset($config['connect_via_database']) && ! isset($config['connect_via_port'])
            && empty($config['server_options']) && empty($config['options']);
    }

    private function matchesLiveTarget(Connection $connection, array $config): bool
    {
        $identity = $connection->selectOne(<<<'SQL'
            SELECT current_database() AS db,
                   current_user AS effective_user,
                   session_user AS login_user,
                   host(inet_server_addr()) AS server_address,
                   inet_server_port() AS server_port,
                   current_schema() AS schema_name,
                   current_schemas(false)::text AS schemas,
                   current_setting('transaction_isolation') AS isolation_level
            SQL, [], false);

        return $identity !== null
            && $identity->db === $config['database']
            && $identity->effective_user === $config['username']
            && $identity->login_user === $config['username']
            && (int) $identity->server_port === 5432
            && filter_var($identity->server_address, FILTER_VALIDATE_IP) !== false
            && (filter_var($config['host'], FILTER_VALIDATE_IP) === false
                || inet_pton($identity->server_address) === inet_pton($config['host']))
            && $identity->schema_name === 'public'
            && $identity->schemas === '{public}'
            && $identity->isolation_level === 'read committed';
    }
}
