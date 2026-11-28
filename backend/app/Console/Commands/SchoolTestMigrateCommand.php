<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Rbac\PermissionCatalog;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Builds the schema of the isolated test database, and nothing else. Every check fails closed: the command refuses
 * unless the environment, the configuration, the live PostgreSQL session and the migration files are exactly the
 * approved ones. --fresh first drops every object in the test schema, so the suite always runs on the current
 * baseline.
 */
final class SchoolTestMigrateCommand extends Command
{
    protected $signature = 'school:test-migrate
                            {--fresh : Drop every table, sequence, view and function in the test schema first}
                            {--force : Confirm without the interactive prompt}';

    protected $description = 'Build the institute schema on the isolated school_platform_test database behind fail-closed identity checks';

    public const EXPECTED_ENV = 'testing';

    public const EXPECTED_HOST = '127.0.0.1';

    public const EXPECTED_PORT = 5432;

    public const EXPECTED_DATABASE = 'school_platform_test';

    public const EXPECTED_USERNAME = 'school_test_runner';

    /** The approved baseline, in order. A file added to database/migrations must be added here too. */
    public const EXPECTED_MIGRATION_FILES = [
        '0001_01_01_000000_create_users_table.php',
        '0001_01_01_000001_create_cache_table.php',
        '0001_01_01_000002_create_jobs_table.php',
        '2026_11_27_100001_create_rbac_tables.php',
        '2026_11_27_100002_create_institute_profile_table.php',
        '2026_11_27_100003_create_people_tables.php',
        '2026_11_27_100004_create_courses_groups_enrollments_tables.php',
        '2026_11_27_200001_create_group_materials_table.php',
        '2026_11_27_200002_create_homework_tables.php',
        '2026_11_27_200003_create_attendance_tables.php',
        '2026_11_27_200004_create_exam_tables.php',
        '2026_11_27_300001_create_chat_tables.php',
        '2026_11_27_300002_create_finance_tables.php',
        '2026_11_27_300003_create_notifications_table.php',
        '2026_11_28_100001_create_online_exam_tables.php',
        '2026_11_28_100002_create_attachments_table.php',
        '2026_11_29_100001_create_question_bank_and_shuffling.php',
        '2026_11_29_100002_create_announcements_table.php',
        '2026_11_30_100001_add_enrollment_notifications.php',
    ];

    public function handle(PermissionCatalog $catalog): int
    {
        $problem = $this->configurationProblem() ?? $this->migrationFilesProblem();
        if ($problem !== null) {
            return $this->refuse($problem);
        }
        if (! $this->option('force') && ! $this->confirm('Rebuild the schema of '.self::EXPECTED_DATABASE.'?', false)) {
            return $this->refuse('The migration was not confirmed.');
        }

        try {
            $connection = DB::connection('pgsql');
            if (($problem = $this->liveSessionProblem($connection)) !== null) {
                return $this->refuse($problem);
            }
            if ($this->option('fresh')) {
                $this->dropSchemaObjects($connection);
                $this->components->twoColumnDetail('Test schema emptied', '<fg=green>DONE</>');
            }

            $exitCode = $this->call('migrate', ['--database' => 'pgsql', '--force' => true]);
            if ($exitCode !== self::SUCCESS) {
                return $this->refuse('The migrations failed. Nothing else was run.');
            }

            $tables = $this->disableAutovacuum($connection);
            $summary = $catalog->sync();
        } catch (Throwable $exception) {
            return $this->refuse('The test schema could not be built: '.preg_replace('/password=[^;\s&]+/i', 'password=***', $exception->getMessage()));
        }

        $this->components->twoColumnDetail('Tables (autovacuum disabled)', (string) $tables);
        $this->components->twoColumnDetail('Permission catalog', json_encode($summary, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    /**
     * The first reason the static configuration is not the approved test target, or null.
     */
    public function configurationProblem(): ?string
    {
        $config = (array) config('database.connections.pgsql', []);

        return match (true) {
            $this->laravel->environment() !== self::EXPECTED_ENV => 'The application environment must be '.self::EXPECTED_ENV.'.',
            $this->laravel->configurationIsCached() => 'The configuration is cached. Clear it so the test environment is read.',
            config('database.default') !== 'pgsql' => 'The default connection must be pgsql.',
            ! empty($config['url']) => 'DB_URL must not be set for the test database.',
            ($config['driver'] ?? null) !== 'pgsql' => 'The pgsql connection must use the pgsql driver.',
            ($config['host'] ?? null) !== self::EXPECTED_HOST => 'The database host must be '.self::EXPECTED_HOST.'.',
            (int) ($config['port'] ?? 0) !== self::EXPECTED_PORT => 'The database port must be '.self::EXPECTED_PORT.'.',
            ($config['database'] ?? null) !== self::EXPECTED_DATABASE => 'The database must be '.self::EXPECTED_DATABASE.'.',
            ($config['username'] ?? null) !== self::EXPECTED_USERNAME => 'The database user must be '.self::EXPECTED_USERNAME.'.',
            default => null,
        };
    }

    /**
     * The first difference between database/migrations and the approved baseline, or null.
     */
    public function migrationFilesProblem(): ?string
    {
        $directory = realpath($this->laravel->databasePath('migrations'));
        if ($directory === false) {
            return 'The migrations directory does not exist.';
        }
        foreach ($this->laravel->make('migrator')->paths() as $path) {
            if (realpath($path) !== $directory) {
                return 'An additional migration path is registered. Only database/migrations is approved.';
            }
        }
        $files = array_map('basename', glob($directory.DIRECTORY_SEPARATOR.'*') ?: []);
        sort($files);

        return $files === self::EXPECTED_MIGRATION_FILES
            ? null
            : 'The migration files do not match the approved baseline. Unexpected: ['
                .implode(', ', array_diff($files, self::EXPECTED_MIGRATION_FILES)).'], missing: ['
                .implode(', ', array_diff(self::EXPECTED_MIGRATION_FILES, $files)).'].';
    }

    /**
     * The first reason the live session is not the approved test target, or null.
     */
    private function liveSessionProblem(Connection $connection): ?string
    {
        $session = $connection->selectOne(<<<'SQL'
            SELECT current_database() AS db, current_user AS usr, session_user AS login, inet_server_port() AS port,
                   current_schema() AS schema_name
            SQL);
        $schema = explode(',', (string) config('database.connections.pgsql.search_path'))[0];

        return match (true) {
            $session === null => 'The live session identity could not be read.',
            $session->db !== self::EXPECTED_DATABASE => 'The live session is connected to another database.',
            $session->usr !== self::EXPECTED_USERNAME || $session->login !== self::EXPECTED_USERNAME => 'The live session runs as another user.',
            (int) $session->port !== self::EXPECTED_PORT => 'The live session runs on another port.',
            $session->schema_name !== trim($schema, ' "') => 'The live session resolves another schema.',
            default => null,
        };
    }

    private function dropSchemaObjects(Connection $connection): void
    {
        $connection->unprepared(<<<'SQL'
            DO $$
            DECLARE item record;
            BEGIN
                FOR item IN SELECT viewname FROM pg_views WHERE schemaname = current_schema() LOOP
                    EXECUTE format('DROP VIEW IF EXISTS %I CASCADE', item.viewname);
                END LOOP;
                FOR item IN SELECT tablename FROM pg_tables WHERE schemaname = current_schema() LOOP
                    EXECUTE format('DROP TABLE IF EXISTS %I CASCADE', item.tablename);
                END LOOP;
                FOR item IN SELECT sequencename FROM pg_sequences WHERE schemaname = current_schema() LOOP
                    EXECUTE format('DROP SEQUENCE IF EXISTS %I CASCADE', item.sequencename);
                END LOOP;
                FOR item IN
                    SELECT p.oid::regprocedure AS signature FROM pg_proc p
                    JOIN pg_namespace n ON n.oid = p.pronamespace
                    WHERE n.nspname = current_schema()
                LOOP
                    EXECUTE format('DROP FUNCTION IF EXISTS %s CASCADE', item.signature);
                END LOOP;
            END
            $$;
            SQL);
    }

    /**
     * Test data is short-lived and rolled back, so background vacuuming only adds noise and lock contention.
     */
    private function disableAutovacuum(Connection $connection): int
    {
        $tables = $connection->table('pg_tables')->whereRaw('schemaname = current_schema()')->pluck('tablename');
        foreach ($tables as $table) {
            $connection->statement('ALTER TABLE '.$connection->getQueryGrammar()->wrapTable($table).' SET (autovacuum_enabled = false)');
        }

        return $tables->count();
    }

    private function refuse(string $message): int
    {
        $this->components->error('Refused: '.$message);

        return self::FAILURE;
    }
}
