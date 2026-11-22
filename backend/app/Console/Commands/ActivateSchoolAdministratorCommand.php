<?php

namespace App\Console\Commands;

use App\Console\Concerns\VerifiesSchoolDatabase;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

class ActivateSchoolAdministratorCommand extends Command
{
    use VerifiesSchoolDatabase;

    protected $signature = 'school:activate-admin
                            {--connection= : Explicitly select the pgsql connection}
                            {--expected-database= : Exact name of this school deployment database}';

    protected $description = 'Interactively activate the approved permissions for the first school administrator';

    private const ROLE = 'school_admin';

    private const TIMESTAMP_FORMAT = 'Y-m-d\TH:i:s.u\Z';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            return $this->refuse('Administrator activation requires interactive confirmation.');
        }

        $expectedDatabase = $this->option('expected-database');
        $config = config('database.connections.pgsql');

        if ($this->option('connection') !== 'pgsql' || ! $this->isSafeActivationTarget($config, $expectedDatabase)) {
            return $this->refuse('Select --connection=pgsql and supply the exact configured database with --expected-database.');
        }

        $catalog = config('school_rbac');

        if (! $this->isValidCatalog($catalog)) {
            return $this->refuse('The initial school RBAC catalog configuration is invalid.');
        }

        try {
            $connection = DB::connection('pgsql');

            if (! $this->isSafeActivationTarget($connection->getConfig(), $expectedDatabase)
                || $connection->getConfig('host') !== $config['host']
                || ! $this->matchesLiveTarget($connection, $config)) {
                return $this->refuse('The live PostgreSQL session does not match the approved target.');
            }

            if (! $this->hasRequiredSchema($connection)) {
                return $this->refuse('The required public schema for administrator activation is missing.');
            }

            $administrator = $this->initialAdministrator($connection);

            if ($administrator === null) {
                return $this->refuse('Expected exactly one user assigned only to the system school_admin role.');
            }

            $this->info("Verified PostgreSQL database {$expectedDatabase} on {$config['host']}:5432 (schema public).");
            $this->info('Initial administrator email '.OutputFormatter::escape($administrator['email']));

            if ($this->ask('Confirm the existing administrator email') !== $administrator['email']) {
                return $this->refuse('The administrator email confirmation does not match.');
            }

            if (! $this->confirm("Activate the approved administrator permissions in {$expectedDatabase}?", false)) {
                return $this->refuse('Administrator activation was not confirmed.');
            }

            $result = $connection->transaction(function () use ($connection, $config, $catalog, $administrator): ?string {
                if (! $this->matchesLiveTarget($connection, $config)) {
                    $this->error('The PostgreSQL session changed before activation.');

                    return null;
                }

                // Use the provisioning lock order for the shared tables, then lock the remaining activation tables.
                $connection->statement('LOCK TABLE public.users, public.roles, public.role_user, public.permission_role, public.permissions, public.school_settings IN SHARE ROW EXCLUSIVE MODE NOWAIT');
                $connection->statement('SET LOCAL row_security = off');

                if ($this->initialAdministrator($connection) !== $administrator) {
                    $this->error('The initial administrator or role assignment changed before activation.');

                    return null;
                }

                return $this->activate($connection, $catalog, $administrator);
            });

            if ($result === null) {
                return self::FAILURE;
            }
        } catch (QueryException $exception) {
            return $this->refuse($exception->getCode() === '55P03'
                ? 'The activation tables are locked by another session. No permissions were changed.'
                : 'Administrator activation failed during a database operation.');
        } catch (Throwable) {
            return $this->refuse('Administrator activation could not be completed.');
        }

        $this->info($result);

        return self::SUCCESS;
    }

    private function isValidCatalog(mixed $catalog): bool
    {
        if (! is_array($catalog)) {
            return false;
        }

        $permissions = $catalog['permissions'] ?? null;

        if (! is_array($permissions) || count($permissions) !== 4
            || ($catalog['version'] ?? null) !== 1
            || ($catalog['group'] ?? null) !== 'school'
            || ($catalog['activation_key'] ?? null) !== 'security.rbac_activation'
            || ($catalog['role_permissions'] ?? null) !== [self::ROLE => array_keys($permissions)]) {
            return false;
        }

        foreach ($permissions as $name => $labels) {
            if (! is_string($name) || ! preg_match('/\Aschool\.[a-z]+\.[a-z]+\z/', $name) || strlen($name) > 100
                || ! is_array($labels) || count($labels) !== 2) {
                return false;
            }

            foreach (['display_name_ar', 'display_name_en'] as $field) {
                if (! is_string($labels[$field] ?? null) || trim($labels[$field]) === '' || mb_strlen($labels[$field]) > 150) {
                    return false;
                }
            }
        }

        return true;
    }

    private function isSafeActivationTarget(mixed $config, mixed $expectedDatabase): bool
    {
        // Restrict DSN fields to this deployment's supported connection configuration.
        $supported = ['driver', 'url', 'host', 'port', 'database', 'username', 'password', 'charset',
            'prefix', 'prefix_indexes', 'search_path', 'sslmode', 'name'];

        return $this->isExpectedConfiguration($config, $expectedDatabase)
            && array_diff(array_keys($config), $supported) === []
            && ($config['charset'] ?? null) === 'utf8'
            && in_array($config['sslmode'] ?? null, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)
            && in_array(getenv('PGHOSTADDR'), [false, ''], true)
            && in_array(getenv('PGSERVICE'), [false, ''], true)
            && in_array(getenv('PGOPTIONS'), [false, ''], true);
    }

    private function hasRequiredSchema(Connection $connection): bool
    {
        $schema = $connection->getSchemaBuilder();

        foreach ([
            'public.users' => ['id', 'email'],
            'public.roles' => ['id', 'name', 'is_system'],
            'public.role_user' => ['user_id', 'role_id'],
            'public.permissions' => ['id', 'name', 'group', 'display_name_ar', 'display_name_en'],
            'public.permission_role' => ['role_id', 'permission_id'],
            'public.school_settings' => ['key', 'value', 'type', 'group', 'is_system', 'is_public'],
        ] as $table => $columns) {
            if (! $schema->hasTable($table) || ! $schema->hasColumns($table, $columns)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{user_id: int, role_id: int, email: string}|null */
    private function initialAdministrator(Connection $connection): ?array
    {
        $users = $connection->table('public.users')->limit(2)->get(['id', 'email']);
        $roles = $connection->table('public.roles')->limit(2)->get(['id', 'name', 'is_system']);
        $assignments = $connection->table('public.role_user')->limit(2)->get(['user_id', 'role_id']);

        if ($users->count() !== 1 || $roles->count() !== 1 || $assignments->count() !== 1) {
            return null;
        }

        $user = $users->first();
        $role = $roles->first();
        $assignment = $assignments->first();

        if ($role->name !== self::ROLE || $role->is_system !== true
            || (int) $assignment->user_id !== (int) $user->id || (int) $assignment->role_id !== (int) $role->id
            || ! is_string($user->email) || preg_match('/[\p{Cc}\p{Cf}]/u', $user->email) !== 0
            || Validator::make(['email' => $user->email], ['email' => ['bail', 'required', 'max:254', 'email:rfc']])->fails()) {
            return null;
        }

        return ['user_id' => (int) $user->id, 'role_id' => (int) $role->id, 'email' => $user->email];
    }

    private function activate(Connection $connection, array $catalog, array $administrator): ?string
    {
        $settings = $connection->table('public.school_settings')->where('key', $catalog['activation_key']);
        $markers = $settings->limit(2)->get();

        if ($markers->isNotEmpty()) {
            if ($markers->count() === 1 && $this->matchesActivation($connection, $catalog, $administrator, $markers->first())) {
                return 'The initial school administrator is already activated. No permissions were changed.';
            }

            $this->error('Existing activation state or permissions differ from the approved catalog. No permissions were changed.');

            return null;
        }

        if ($connection->table('public.permissions')->exists() || $connection->table('public.permission_role')->exists()) {
            $this->error('A permission catalog or role grants already exist without the activation marker.');

            return null;
        }

        $grants = [];
        foreach ($catalog['role_permissions'][self::ROLE] as $name) {
            $permissionId = $connection->table('public.permissions')->insertGetId([
                'name' => $name,
                'group' => $catalog['group'],
                ...$catalog['permissions'][$name],
            ]);

            $grants[] = ['role_id' => $administrator['role_id'], 'permission_id' => $permissionId];
        }

        $activatedAt = $connection->scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL, [], false);

        if (! $connection->table('public.permission_role')->insert($grants)
            || ! $settings->insert([
                'key' => $catalog['activation_key'],
                'group' => 'security',
                'type' => 'json',
                'value' => json_encode([
                    'catalog_version' => $catalog['version'],
                    'administrator_user_id' => $administrator['user_id'],
                    'activated_at' => $activatedAt,
                ], JSON_THROW_ON_ERROR),
                'is_system' => true,
                'is_public' => false,
            ])
            || ! $this->matchesActivation($connection, $catalog, $administrator, $settings->get()->sole())) {
            throw new RuntimeException('The administrator activation could not be saved completely.');
        }

        return 'The initial school administrator was activated with the four approved permissions.';
    }

    private function matchesActivation(Connection $connection, array $catalog, array $administrator, ?object $marker): bool
    {
        if ($marker === null || $marker->type !== 'json' || $marker->group !== 'security'
            || $marker->is_system !== true || $marker->is_public !== false || ! is_string($marker->value)) {
            return false;
        }

        $state = json_decode($marker->value, true);
        $timestamp = $state['activated_at'] ?? null;

        if (! is_array($state) || count($state) !== 3
            || ($state['catalog_version'] ?? null) !== $catalog['version']
            || ($state['administrator_user_id'] ?? null) !== $administrator['user_id']
            || ! is_string($timestamp) || strlen($timestamp) !== 27 || str_contains($timestamp, "\0")) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!'.self::TIMESTAMP_FORMAT, $timestamp, new DateTimeZone('UTC'));

        if ($parsed === false || $parsed->format(self::TIMESTAMP_FORMAT) !== $timestamp) {
            return false;
        }

        $expectedNames = $catalog['role_permissions'][self::ROLE];
        $count = count($expectedNames);
        $permissions = $connection->table('public.permissions')->limit($count + 1)
            ->get(['id', 'name', 'group', 'display_name_ar', 'display_name_en']);
        $grants = $connection->table('public.permission_role')->limit($count + 1)->get(['role_id', 'permission_id']);

        if ($permissions->count() !== $count || $grants->count() !== $count) {
            return false;
        }

        $permissions = $permissions->keyBy('name');
        $permissionIds = [];
        foreach ($expectedNames as $name) {
            $permission = $permissions->get($name);
            $labels = $catalog['permissions'][$name];

            if ($permission === null || $permission->group !== $catalog['group']
                || $permission->display_name_ar !== $labels['display_name_ar']
                || $permission->display_name_en !== $labels['display_name_en']) {
                return false;
            }

            $permissionIds[] = (int) $permission->id;
        }

        $grantedIds = $grants->pluck('permission_id')->map(fn ($id) => (int) $id)->all();
        sort($permissionIds);
        sort($grantedIds);

        return $permissionIds === $grantedIds
            && $grants->every(fn (object $grant) => (int) $grant->role_id === $administrator['role_id']);
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
