<?php

namespace App\Console\Commands;

use App\Console\Concerns\VerifiesSchoolDatabase;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

class UpgradeSchoolPermissionsCommand extends Command
{
    use VerifiesSchoolDatabase;

    protected $signature = 'school:upgrade-permissions
                            {--to= : Target catalog version (2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, or 25)}
                            {--connection= : Explicitly select the pgsql connection}
                            {--expected-database= : Exact name of this school deployment database}';

    protected $description = 'Interactively grant the approved academic permissions for a catalog version to the initial school administrator';

    private const ROLE = 'school_admin';

    private const ACTIVATION_KEY = 'security.rbac_activation';

    private const UPGRADE_PERMISSIONS = [
        2 => ['academic.years.view', 'academic.years.manage'],
        3 => ['academic.terms.view', 'academic.terms.manage'],
        4 => ['academic.stages.view', 'academic.stages.manage'],
        5 => ['academic.grades.view', 'academic.grades.manage'],
        6 => ['academic.sections.view', 'academic.sections.manage'],
        7 => ['academic.students.view', 'academic.students.manage'],
        8 => ['academic.enrollments.view', 'academic.enrollments.manage'],
        9 => ['academic.guardians.view', 'academic.guardians.manage'],
        10 => ['academic.teachers.view', 'academic.teachers.manage'],
        11 => ['academic.subjects.view', 'academic.subjects.manage'],
        12 => ['academic.curriculum.view', 'academic.curriculum.manage'],
        13 => ['academic.teacher_assignments.view', 'academic.teacher_assignments.manage'],
        14 => ['academic.timetables.view', 'academic.timetables.manage'],
        15 => ['academic.attendance.view', 'academic.attendance.manage'],
        16 => ['academic.assessments.view', 'academic.assessments.manage'],
        17 => ['academic.marks.view', 'academic.marks.manage'],
        18 => ['admin.users.view', 'admin.users.manage', 'admin.roles.view', 'admin.roles.manage'],
        19 => [
            'academic.calendar.lock', 'academic.timetables.view_own', 'academic.attendance.view_own',
            'academic.attendance.manage_own', 'academic.assessments.view_own', 'academic.assessments.manage_own',
            'academic.marks.view_own', 'academic.marks.manage_own',
        ],
        20 => [
            'academic.enrollments.promote',
            'academic.admissions.view',
            'academic.admissions.manage',
            'academic.staff.view',
            'academic.staff.manage',
            'academic.rooms.view',
            'academic.rooms.manage',
            'academic.holidays.view',
            'academic.holidays.manage',
        ],
        21 => [
            'academic.daily_attendance.view',
            'academic.daily_attendance.manage',
            'academic.daily_attendance.view_own',
            'academic.daily_attendance.manage_own',
            'academic.staff_attendance.view',
            'academic.staff_attendance.manage',
            'academic.grading.view',
            'academic.grading.manage',
            'academic.results.view',
            'academic.results.publish',
            'academic.report_cards.view',
        ],
        22 => [
            'finance.fees.view',
            'finance.fees.manage',
            'finance.discounts.view',
            'finance.discounts.manage',
            'finance.invoices.view',
            'finance.invoices.manage',
            'finance.payments.view',
            'finance.payments.manage',
            'finance.refunds.manage',
            'finance.accounts.view',
        ],
        23 => [
            'admin.audit_logs.view',
        ],
        24 => [
            'communications.announcements.view',
            'communications.announcements.manage',
        ],
        25 => [
            'reports.academic.export',
            'reports.finance.export',
        ],
    ];

    /** Catalog versions whose permissions belong to a group other than "academic". */
    private const CATALOG_GROUPS = [18 => 'admin', 22 => 'finance', 23 => 'admin', 24 => 'communications', 25 => 'reports'];

    private const TIMESTAMP_FORMAT = 'Y-m-d\TH:i:s.u\Z';

    private const MARKER_METADATA = ['type' => 'json', 'group' => 'security', 'is_system' => true, 'is_public' => false];

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            return $this->refuse('The permission upgrade requires interactive confirmation.');
        }

        $requested = $this->option('to');
        $version = is_string($requested) && preg_match('/\A[1-9][0-9]*\z/', $requested) === 1
            && array_key_exists((int) $requested, self::UPGRADE_PERMISSIONS) ? (int) $requested : null;
        if ($version === null) {
            $supported = array_map(fn (int $supported): string => "--to={$supported}", array_keys(self::UPGRADE_PERMISSIONS));

            return $this->refuse('Supply a supported target version with '.implode(', ', array_slice($supported, 0, -1)).', or '.end($supported).'.');
        }

        $database = $this->option('expected-database');
        $config = config('database.connections.pgsql');
        if ($this->option('connection') !== 'pgsql' || ! $this->isSafeUpgradeTarget($config, $database)) {
            return $this->refuse('Select --connection=pgsql and supply the exact configured database with --expected-database.');
        }

        $v1 = config('school_rbac');
        $catalogs = [];
        for ($catalogVersion = 2; $catalogVersion <= $version; $catalogVersion++) {
            $catalogs[$catalogVersion] = config("school_rbac_upgrades.{$catalogVersion}");
        }
        if (! $this->validCatalogs($v1, $catalogs)) {
            return $this->refuse('The permission catalogs are invalid.');
        }

        try {
            $connection = DB::connection('pgsql');
            $resolved = $connection->getConfig();
            if (! $this->isSafeUpgradeTarget($resolved, $database) || $resolved['host'] !== $config['host']) {
                return $this->refuse('The live PostgreSQL session does not match the approved target.');
            }

            $address = $this->verifiedHostAddress($connection, $config['host']);
            $target = array_replace($config, ['host' => $address]);
            if ($address === null || ! $this->matchesLiveTarget($connection, $target)) {
                return $this->refuse('The live PostgreSQL session does not match the approved target.');
            }

            if (! $this->hasRequiredSchema($connection)) {
                return $this->refuse('The required public schema or constraints for the permission upgrade are missing.');
            }

            $before = $this->upgradeState($connection, $v1, $catalogs);
            if ($before === null) {
                return self::FAILURE;
            }

            if ($before['status'] === 'pending' && ! $this->confirmUpgrade($target, $before, $catalogs[$version], $version)) {
                return self::FAILURE;
            }

            $result = $connection->transaction(function () use ($connection, $target, $before, $v1, $catalogs, $version): ?string {
                if (! $this->matchesLiveTarget($connection, $target)) {
                    $this->error('The PostgreSQL session changed before the permission upgrade.');

                    return null;
                }

                // Use the same lock order as the initial activation command.
                $connection->statement('LOCK TABLE public.users, public.roles, public.role_user, public.permission_role, public.permissions, public.school_settings IN SHARE ROW EXCLUSIVE MODE NOWAIT');
                $connection->statement('SET LOCAL row_security = off');

                if (! $this->hasRequiredSchema($connection)) {
                    $this->error('The public schema changed before the permission upgrade.');

                    return null;
                }

                $current = $this->upgradeState($connection, $v1, $catalogs);
                if ($current === null) {
                    return null;
                }

                if ($current !== $before) {
                    $this->error('The permission state or administrator membership changed before the upgrade.');

                    return null;
                }

                if ($current['status'] === 'pending') {
                    $this->applyUpgrade($connection, $current['role_id'], $catalogs[$version], $version);
                    $applied = $this->upgradeState($connection, $v1, $catalogs);
                    $expected = [...$current, 'status' => 'applied'];
                    if ($applied === null || array_intersect_key($applied, $expected) !== $expected) {
                        throw new RuntimeException('The saved permission upgrade could not be verified.');
                    }
                }

                return $current['status'];
            });
        } catch (QueryException $exception) {
            return $this->refuse($exception->getCode() === '55P03'
                ? 'The permission upgrade tables are locked by another session.'
                : 'The permission upgrade failed during a database operation.');
        } catch (Throwable) {
            return $this->refuse('The permission upgrade could not be completed.');
        }

        return match ($result) {
            'pending' => $this->succeed("Permission catalog version {$version} was applied."),
            'applied' => $this->succeed("Permission catalog version {$version} is already applied."),
            'grants_changed' => $this->refuse("Permission catalog version {$version} was previously applied, but its grants have changed. Restoration requires separate authorization."),
            default => self::FAILURE,
        };
    }

    private function isSafeUpgradeTarget(mixed $config, mixed $database): bool
    {
        $supported = ['driver', 'url', 'host', 'port', 'database', 'username', 'password', 'charset',
            'prefix', 'prefix_indexes', 'search_path', 'sslmode', 'name'];

        return $this->isExpectedConfiguration($config, $database)
            && array_diff(array_keys($config), $supported) === []
            && ($config['charset'] ?? null) === 'utf8'
            && in_array($config['sslmode'] ?? null, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)
            && array_all(['PGHOSTADDR', 'PGSERVICE', 'PGSERVICEFILE', 'PGOPTIONS'], fn (string $key): bool => in_array(getenv($key), [false, ''], true));
    }

    private function verifiedHostAddress(Connection $connection, string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }

        $address = $connection->scalar('SELECT host(inet_server_addr())', [], false);
        if (! is_string($address) || filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $addresses = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            ? (gethostbynamel($host) ?: [])
            : array_column(dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_any($addresses, fn (string $ip): bool => inet_pton($ip) === inet_pton($address)) ? $address : null;
    }

    private function validCatalogs(mixed $v1, array $catalogs): bool
    {
        $v1Names = ['school.profile.view', 'school.profile.update', 'school.settings.view', 'school.settings.update'];

        if (! is_array($v1)
            || ($v1['version'] ?? null) !== 1 || ($v1['group'] ?? null) !== 'school'
            || ($v1['activation_key'] ?? null) !== self::ACTIVATION_KEY
            || ($v1['role_permissions'] ?? null) !== [self::ROLE => $v1Names]) {
            return false;
        }

        foreach ([1 => $v1] + $catalogs as $version => $catalog) {
            if ($version > 1 && (! is_array($catalog) || ($catalog['source_version'] ?? null) !== $version - 1
                || ($catalog['group'] ?? null) !== (self::CATALOG_GROUPS[$version] ?? 'academic'))) {
                return false;
            }

            $names = $version === 1 ? $v1Names : self::UPGRADE_PERMISSIONS[$version];
            $permissions = $catalog['permissions'] ?? null;
            if (! is_array($permissions) || array_keys($permissions) !== $names) {
                return false;
            }

            foreach ($permissions as $labels) {
                if (! is_array($labels) || count($labels) !== 2
                    || ! array_all(['display_name_ar', 'display_name_en'], function (string $field) use ($labels): bool {
                        $label = $labels[$field] ?? null;

                        return is_string($label) && trim($label) !== '' && mb_strlen($label) <= 150;
                    })) {
                    return false;
                }
            }
        }

        return true;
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

        $constraints = collect($connection->selectFromWriteConnection(<<<'SQL'
            SELECT t.relname AS table_name, concat_ws('|', c.contype, local_columns.names,
                target_namespace.nspname, referenced_table.relname, target_columns.names,
                CASE WHEN c.contype = 'f' THEN c.confdeltype END) AS definition
            FROM pg_catalog.pg_constraint c
            JOIN pg_catalog.pg_class t ON t.oid = c.conrelid
            JOIN pg_catalog.pg_namespace n ON n.oid = t.relnamespace
            LEFT JOIN pg_catalog.pg_index i ON i.indexrelid = c.conindid
            LEFT JOIN pg_catalog.pg_class referenced_table ON referenced_table.oid = c.confrelid
            LEFT JOIN pg_catalog.pg_namespace target_namespace ON target_namespace.oid = referenced_table.relnamespace
            CROSS JOIN LATERAL (
                SELECT string_agg(a.attname, ',' ORDER BY k.ordinality) AS names
                FROM unnest(c.conkey) WITH ORDINALITY k(number, ordinality)
                JOIN pg_catalog.pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.number
            ) local_columns
            CROSS JOIN LATERAL (
                SELECT string_agg(a.attname, ',' ORDER BY k.ordinality) AS names
                FROM unnest(c.confkey) WITH ORDINALITY k(number, ordinality)
                JOIN pg_catalog.pg_attribute a ON a.attrelid = c.confrelid AND a.attnum = k.number
            ) target_columns
            WHERE n.nspname = 'public' AND c.convalidated AND NOT c.condeferrable
              AND (c.contype = 'f' OR (c.contype IN ('p', 'u') AND i.indisvalid AND i.indisready))
            SQL))->groupBy('table_name');

        foreach ([
            'users' => ['p|id'],
            'roles' => ['p|id', 'u|name'],
            'permissions' => ['p|id', 'u|name'],
            'role_user' => ['p|user_id,role_id', 'f|user_id|public|users|id|c', 'f|role_id|public|roles|id|c'],
            'permission_role' => ['p|role_id,permission_id', 'f|role_id|public|roles|id|c', 'f|permission_id|public|permissions|id|c'],
            'school_settings' => ['u|key'],
        ] as $table => $expected) {
            if (array_diff($expected, $constraints->get($table, collect())->pluck('definition')->all()) !== []) {
                return false;
            }
        }

        return true;
    }

    private function upgradeState(Connection $connection, array $v1, array $catalogs): ?array
    {
        $upgradeKeys = array_map($this->upgradeKey(...), array_keys(self::UPGRADE_PERMISSIONS));
        $markers = $connection->table('public.school_settings')
            ->whereIn('key', [self::ACTIVATION_KEY, ...$upgradeKeys])->get()->keyBy('key');
        $activation = $this->markerData($markers->get(self::ACTIVATION_KEY));
        $administratorId = $activation['administrator_user_id'] ?? null;
        if ($activation === null || count($activation) !== 3 || ($activation['catalog_version'] ?? null) !== 1
            || ! is_int($administratorId) || $administratorId < 1 || ! $this->validTimestamp($activation['activated_at'] ?? null)) {
            $this->error('The version 1 activation record is missing or invalid.');

            return null;
        }

        $role = $connection->table('public.roles')->where('name', self::ROLE)->first(['id', 'is_system']);
        if ($role === null || $role->is_system !== true || (int) $role->id < 1) {
            $this->error('The expected system school_admin role is missing or invalid.');

            return null;
        }

        $roleId = (int) $role->id;
        $members = $connection->table('public.role_user as membership')
            ->join('public.users as member', 'member.id', '=', 'membership.user_id')
            ->where('membership.role_id', $roleId)->orderBy('member.id')->limit(2)->get(['member.id', 'member.email']);
        $administrator = $members->first();
        if ($members->count() !== 1
            || (int) $administrator->id !== $administratorId || ! is_string($administrator->email)
            || preg_match('/[\p{Cc}\p{Cf}]/u', $administrator->email) !== 0
            || Validator::make(['email' => $administrator->email], ['email' => ['required', 'max:254', 'email:rfc']])->fails()) {
            $this->error('Expected the version 1 administrator to be the sole member of the system school_admin role.');

            return null;
        }

        $originalPermissions = $this->permissionIds($this->permissionRows($connection, $v1), $v1);
        if ($originalPermissions === null) {
            $this->error('The version 1 permission definitions do not match the activation catalog.');

            return null;
        }

        $originalGrants = $connection->table('public.permission_role')->where('role_id', $roleId)
            ->whereIn('permission_id', array_values($originalPermissions))->orderBy('permission_id')->pluck('permission_id')->all();
        $state = [
            'role_id' => $roleId, 'email' => $administrator->email,
            'activation' => $activation, 'v1_permissions' => $originalPermissions, 'v1_grants' => $originalGrants,
            'previous_upgrades' => [],
        ];

        $targetVersion = array_key_last($catalogs);
        foreach (array_reverse(self::UPGRADE_PERMISSIONS, preserve_keys: true) as $newerVersion => $names) {
            if ($newerVersion <= $targetVersion) {
                break;
            }

            if ($markers->has($this->upgradeKey($newerVersion))
                || $connection->table('public.permissions')->whereIn('name', $names)->exists()) {
                $this->error("Version {$newerVersion} permission state exists. Use --to={$newerVersion} to inspect the newer upgrade.");

                return null;
            }
        }

        foreach ($catalogs as $version => $catalog) {
            $upgrade = $this->versionState($connection, $catalog, $version, $roleId, $markers->get($this->upgradeKey($version)));
            if ($upgrade === null) {
                return null;
            }

            if ($version === $targetVersion) {
                return [...$state, ...$upgrade];
            }

            if ($upgrade['status'] === 'pending') {
                $this->error("Permission catalog version {$version} must be applied before version {$targetVersion}.");

                return null;
            }

            if ($upgrade['unexpected_grantee']) {
                $this->error("Version {$version} permissions have unexpected role assignments.");

                return null;
            }

            $state['previous_upgrades'][$version] = $upgrade;
        }

        return null;
    }

    private function versionState(Connection $connection, array $catalog, int $version, int $roleId, ?object $marker): ?array
    {
        $rows = $this->permissionRows($connection, $catalog);
        if ($marker === null && $rows->isEmpty()) {
            return ['status' => 'pending'];
        }

        $record = $this->markerData($marker);
        $ids = $this->permissionIds($rows, $catalog);
        $recordedIds = $record['permissions'] ?? null;
        if (is_array($recordedIds)) {
            ksort($recordedIds);
        }

        if ($record === null || count($record) !== 6 || ($record['source_version'] ?? null) !== $catalog['source_version']
            || ($record['target_version'] ?? null) !== $version || ($record['role_id'] ?? null) !== $roleId
            || ($record['role_name'] ?? null) !== self::ROLE || ! $this->validTimestamp($record['applied_at'] ?? null)
            || $ids === null || $recordedIds !== $ids) {
            $this->error("The existing version {$version} permission state or upgrade record is invalid.");

            return null;
        }

        $grants = $connection->table('public.permission_role')->whereIn('permission_id', array_values($ids))
            ->orderBy('permission_id')->orderBy('role_id')->get(['permission_id', 'role_id'])
            ->map(fn (object $grant): array => [(int) $grant->permission_id, (int) $grant->role_id])->all();

        $unexpectedGrantee = array_any($grants, fn (array $grant): bool => $grant[1] !== $roleId);

        return [
            'status' => count($grants) === count($ids) && ! $unexpectedGrantee ? 'applied' : 'grants_changed',
            'upgrade' => $record,
            'grants' => $grants,
            'unexpected_grantee' => $unexpectedGrantee,
        ];
    }

    private function upgradeKey(int $version): string
    {
        return 'security.rbac_upgrade.v'.$version;
    }

    private function markerData(?object $marker): ?array
    {
        if ($marker === null || ! is_string($marker->value)) {
            return null;
        }

        foreach (self::MARKER_METADATA as $column => $expected) {
            if ($marker->{$column} !== $expected) {
                return null;
            }
        }

        $value = json_decode($marker->value, true);

        return is_array($value) ? $value : null;
    }

    private function validTimestamp(mixed $value): bool
    {
        if (! is_string($value) || strlen($value) !== 27 || str_contains($value, "\0")) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!'.self::TIMESTAMP_FORMAT, $value, new DateTimeZone('UTC'));

        return $parsed !== false && $parsed->format(self::TIMESTAMP_FORMAT) === $value;
    }

    private function permissionRows(Connection $connection, array $catalog): Collection
    {
        return $connection->table('public.permissions')->whereIn('name', array_keys($catalog['permissions']))
            ->get(['id', 'name', 'group', 'display_name_ar', 'display_name_en'])->keyBy('name');
    }

    private function permissionIds(Collection $rows, array $catalog): ?array
    {
        $ids = [];
        foreach ($catalog['permissions'] as $name => $labels) {
            $row = $rows->get($name);
            if ($row === null || $row->group !== $catalog['group'] || (int) $row->id < 1
                || $row->display_name_ar !== $labels['display_name_ar'] || $row->display_name_en !== $labels['display_name_en']) {
                return null;
            }

            $ids[$name] = (int) $row->id;
        }

        ksort($ids);

        return $ids;
    }

    private function confirmUpgrade(array $target, array $state, array $catalog, int $version): bool
    {
        $database = $target['database'];
        $this->info("Verified PostgreSQL database {$database} on {$target['host']}:5432 (schema public).");
        $this->info('System role '.self::ROLE.' (ID '.$state['role_id'].').');
        $this->info('Current role member: '.OutputFormatter::escape($state['email']));
        $this->info('New permissions: '.implode(', ', array_keys($catalog['permissions'])));
        $this->info('Version 1 grants present: '.count($state['v1_grants']).'/4.');
        foreach ($state['previous_upgrades'] as $previousVersion => $upgrade) {
            $this->info("Version {$previousVersion} grants present: ".count($upgrade['grants']).'/'.count(self::UPGRADE_PERMISSIONS[$previousVersion]).'.');
        }

        if ($this->ask('Confirm the existing administrator email') !== $state['email']) {
            $this->error('The administrator email confirmation does not match.');

            return false;
        }

        if (! $this->confirm("Apply permission catalog version {$version} in {$database}?", false)) {
            $this->error('The permission upgrade was not confirmed.');

            return false;
        }

        return true;
    }

    private function applyUpgrade(Connection $connection, int $roleId, array $catalog, int $version): void
    {
        $ids = [];
        $grants = [];
        foreach ($catalog['permissions'] as $name => $labels) {
            $ids[$name] = (int) $connection->table('public.permissions')->insertGetId([
                'name' => $name, 'group' => $catalog['group'], ...$labels,
            ]);
            $grants[] = ['role_id' => $roleId, 'permission_id' => $ids[$name]];
        }

        $appliedAt = $connection->scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL, [], false);

        if (! $this->validTimestamp($appliedAt) || ! $connection->table('public.permission_role')->insert($grants)
            || ! $connection->table('public.school_settings')->insert([
                'key' => $this->upgradeKey($version),
                'value' => json_encode([
                    'source_version' => $catalog['source_version'], 'target_version' => $version, 'role_id' => $roleId, 'role_name' => self::ROLE,
                    'permissions' => $ids, 'applied_at' => $appliedAt,
                ], JSON_THROW_ON_ERROR),
                ...self::MARKER_METADATA,
            ])) {
            throw new RuntimeException('The permission upgrade could not be saved completely.');
        }
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }

    private function succeed(string $message): int
    {
        $this->info($message);

        return self::SUCCESS;
    }
}
