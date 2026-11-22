<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

class SchoolTestMigrateCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'school:test-migrate
                            {--force : Explicitly confirm migration execution without interactive prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Safely executes the initial core migrations on the isolated school_platform_test database under strict fail-closed guards';

    /**
     * Expected safe environment constants.
     */
    public const EXPECTED_ENV = 'testing';
    public const EXPECTED_DRIVER = 'pgsql';
    public const EXPECTED_HOST = '127.0.0.1';
    public const EXPECTED_PORT = 5432;
    public const EXPECTED_DATABASE = 'school_platform_test';
    public const EXPECTED_USERNAME = 'school_test_runner';
    public const EXPECTED_SCHEMA = 'public';

    /**
     * Expected 16 migration source files in exact sequence.
     */
    public const EXPECTED_MIGRATION_FILES = [
        '0001_01_01_000000_create_users_table.php',
        '0001_01_01_000001_create_cache_table.php',
        '0001_01_01_000002_create_jobs_table.php',
        '2026_11_09_000001_create_school_profile_table.php',
        '2026_11_09_000002_create_school_settings_table.php',
        '2026_11_09_000003_create_core_rbac_tables.php',
        '2026_11_09_000004_create_academic_calendar_tables.php',
        '2026_11_09_000005_create_educational_structure_tables.php',
        '2026_11_09_000006_create_subjects_and_curriculum_tables.php',
        '2026_11_09_000007_create_teachers_table.php',
        '2026_11_09_000008_create_teacher_class_assignments_table.php',
        '2026_11_09_000009_create_guardians_table.php',
        '2026_11_09_000010_create_students_table.php',
        '2026_11_09_000011_create_guardian_student_table.php',
        '2026_11_09_000012_create_student_enrollments_table.php',
        '2026_11_09_000013_create_student_section_transfers_table.php',
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->components->info('Initiating Fail-Closed Preflight Checks for School Test Database...');

        // 1. Mandatory Preflight Validation (Static & Config checks before any connection)
        if (! $this->validateStaticConfiguration()) {
            return self::FAILURE;
        }

        // 2. Validate Exact Migration Allowlist & Discovered Paths
        if (! $this->validateMigrationAllowlist()) {
            return self::FAILURE;
        }

        // 3. Deliberate Confirmation Check
        if (! $this->confirmExecution()) {
            return self::FAILURE;
        }

        // 4. Live Session Identity & PostgreSQL Engine Verification
        if (! $this->validateLiveDatabaseSession()) {
            return self::FAILURE;
        }

        // 5. Native In-Process Migration Execution
        return $this->executeGuardedMigration();
    }

    /**
     * Validate application environment and configuration state statically.
     */
    public function validateStaticConfiguration(): bool
    {
        // A. Verify Application Environment
        $currentEnv = $this->laravel->environment();
        if ($currentEnv !== self::EXPECTED_ENV) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Application environment must be [%s], but detected [%s].',
                self::EXPECTED_ENV,
                $currentEnv
            ));
            return false;
        }

        // B. Verify Configuration is NOT Cached
        if ($this->laravel->configurationIsCached()) {
            $this->components->error(
                'Fail-Closed Abort: Configuration is cached. Cached config may bypass environment isolation. Aborting.'
            );
            return false;
        }

        // C. Verify Resolved Database Configuration
        $config = $this->laravel->make('config');
        $defaultConn = (string) $config->get('database.default');
        if ($defaultConn !== self::EXPECTED_DRIVER) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Default database connection must be [%s], but detected [%s].',
                self::EXPECTED_DRIVER,
                $defaultConn
            ));
            return false;
        }

        $connConfig = $config->get("database.connections.{$defaultConn}", []);

        // Reject DB_URL override
        if (! empty($connConfig['url'])) {
            $this->components->error(
                'Fail-Closed Abort: Database URL override (DB_URL) must not be configured in test environment.'
            );
            return false;
        }

        // Driver check
        $driver = $connConfig['driver'] ?? null;
        if ($driver !== self::EXPECTED_DRIVER) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Driver must be [%s], detected [%s].',
                self::EXPECTED_DRIVER,
                (string) $driver
            ));
            return false;
        }

        // Host check
        $host = $connConfig['host'] ?? null;
        if ($host !== self::EXPECTED_HOST) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Host must be [%s], detected [%s].',
                self::EXPECTED_HOST,
                (string) $host
            ));
            return false;
        }

        // Port check
        $port = isset($connConfig['port']) ? (int) $connConfig['port'] : null;
        if ($port !== self::EXPECTED_PORT) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Port must be [%d], detected [%s].',
                self::EXPECTED_PORT,
                var_export($port, true)
            ));
            return false;
        }

        // Database name check
        $database = $connConfig['database'] ?? null;
        if ($database !== self::EXPECTED_DATABASE) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Database name must be [%s], detected [%s].',
                self::EXPECTED_DATABASE,
                (string) $database
            ));
            return false;
        }

        // Username check
        $username = $connConfig['username'] ?? null;
        if ($username !== self::EXPECTED_USERNAME) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Configured username must be [%s], detected [%s].',
                self::EXPECTED_USERNAME,
                (string) $username
            ));
            return false;
        }

        $this->components->twoColumnDetail('Static Environment & Config', '<fg=green;options=bold>PASSED</>');
        return true;
    }

    /**
     * Validate exact migration allowlist against Migrator paths, discovered files, and filesystem.
     */
    public function validateMigrationAllowlist(): bool
    {
        $approvedDirectory = realpath($this->laravel->databasePath('migrations'));

        if ($approvedDirectory === false) {
            $this->components->error('Fail-Closed Abort: Migrations directory does not exist.');
            return false;
        }

        $migrator = $this->laravel->make('migrator');

        // 1. Verify registered migrator paths: strictly only the approved migrations directory is allowed
        $registeredPaths = $migrator->paths();
        foreach ($registeredPaths as $path) {
            $realRegistered = realpath($path);
            if ($realRegistered === false || $realRegistered !== $approvedDirectory) {
                $this->components->error(sprintf(
                    'Fail-Closed Abort: Unapproved migration path registered in Migrator: [%s]. Only [%s] is authorized.',
                    $path,
                    $approvedDirectory
                ));
                return false;
            }
        }

        // 2. Discover all executable migration files via Laravel Migrator
        $discoveredFiles = $migrator->getMigrationFiles([$approvedDirectory]);
        $discoveredBasenames = array_values(array_map('basename', array_values($discoveredFiles)));

        // 3. Direct physical filesystem scan of database/migrations
        $phpFilesOnDisk = glob($approvedDirectory . DIRECTORY_SEPARATOR . '*.php') ?: [];
        $diskBasenames = array_values(array_map('basename', $phpFilesOnDisk));
        sort($diskBasenames);

        // Check A: Any missing expected migration
        $missingFiles = array_diff(self::EXPECTED_MIGRATION_FILES, $discoveredBasenames);
        if (! empty($missingFiles)) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Expected migration files missing: [%s].',
                implode(', ', $missingFiles)
            ));
            return false;
        }

        // Check B: Any unexpected extra migration discovered by Migrator
        $extraDiscovered = array_diff($discoveredBasenames, self::EXPECTED_MIGRATION_FILES);
        if (! empty($extraDiscovered)) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Unexpected migration files discovered: [%s].',
                implode(', ', $extraDiscovered)
            ));
            return false;
        }

        // Check C: Any unexpected extra PHP file physically located in database/migrations
        $extraOnDisk = array_diff($diskBasenames, self::EXPECTED_MIGRATION_FILES);
        if (! empty($extraOnDisk)) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Unexpected extra PHP files in migrations directory: [%s].',
                implode(', ', $extraOnDisk)
            ));
            return false;
        }

        // Check D: Exact file count check
        if (count($discoveredBasenames) !== count(self::EXPECTED_MIGRATION_FILES)) {
            $this->components->error(sprintf(
                'Fail-Closed Abort: Expected exactly [%d] migrations, discovered [%d].',
                count(self::EXPECTED_MIGRATION_FILES),
                count($discoveredBasenames)
            ));
            return false;
        }

        // Check E: Exact ordered sequence matching
        if ($discoveredBasenames !== self::EXPECTED_MIGRATION_FILES) {
            $this->components->error('Fail-Closed Abort: Discovered migration sequence does not match approved order.');
            return false;
        }

        $this->components->twoColumnDetail(
            sprintf('Exact Migration Allowlist (%d files)', count(self::EXPECTED_MIGRATION_FILES)),
            '<fg=green;options=bold>VERIFIED (EXACT MATCH)</>'
        );
        return true;
    }

    /**
     * Require explicit, deliberate confirmation before execution.
     */
    public function confirmExecution(): bool
    {
        if ($this->option('force')) {
            $this->components->twoColumnDetail('Execution Confirmation', '<fg=yellow;options=bold>CONFIRMED (--force)</>');
            return true;
        }

        $confirmed = $this->confirm(
            sprintf('Are you sure you want to execute migrations on isolated test database [%s]?', self::EXPECTED_DATABASE),
            false
        );

        if (! $confirmed) {
            $this->components->warn('Fail-Closed Abort: Migration execution cancelled by user. Halting.');
            return false;
        }

        $this->components->twoColumnDetail('Execution Confirmation', '<fg=green;options=bold>CONFIRMED (interactive)</>');
        return true;
    }

    /**
     * Query live PostgreSQL session to verify database, user, port, search path, schema emptiness, and privileges.
     */
    public function validateLiveDatabaseSession(): bool
    {
        try {
            $connection = $this->getDatabaseConnection();

            // A. Live Session Identity, Search Path & Effective Schema
            $session = $connection->selectOne(
                "SELECT 
                    current_database() AS db, 
                    current_user AS usr, 
                    inet_server_port() AS port, 
                    current_setting('search_path') AS search_path,
                    current_schema() AS effective_schema,
                    current_schemas(false)::text AS effective_schemas"
            );

            if (! $session) {
                $this->components->error('Fail-Closed Abort: Failed to retrieve active session identity from PostgreSQL.');
                return false;
            }

            $actualDb = (string) ($session->db ?? '');
            $actualUser = (string) ($session->usr ?? '');
            $actualPort = (int) ($session->port ?? 0);
            $actualSearchPath = (string) ($session->search_path ?? '');
            $effectiveSchema = isset($session->effective_schema) ? (string) $session->effective_schema : '';

            if ($actualDb !== self::EXPECTED_DATABASE) {
                $this->components->error(sprintf(
                    'Fail-Closed Abort: Live session database is [%s], expected [%s].',
                    $actualDb,
                    self::EXPECTED_DATABASE
                ));
                return false;
            }

            if ($actualUser !== self::EXPECTED_USERNAME) {
                $this->components->error(sprintf(
                    'Fail-Closed Abort: Live session user is [%s], expected [%s].',
                    $actualUser,
                    self::EXPECTED_USERNAME
                ));
                return false;
            }

            if ($actualPort !== self::EXPECTED_PORT) {
                $this->components->error(sprintf(
                    'Fail-Closed Abort: Live session port is [%d], expected [%d].',
                    $actualPort,
                    self::EXPECTED_PORT
                ));
                return false;
            }

            // Verify search path contains 'public' and only authorized tokens ('public', '$user')
            $searchPathParts = array_map(function ($part) {
                return trim(str_replace('"', '', $part));
            }, explode(',', $actualSearchPath));

            if (! in_array('public', $searchPathParts, true)) {
                $this->components->error(sprintf(
                    'Fail-Closed Abort: Search path [%s] does not include public schema. Aborting.',
                    $actualSearchPath
                ));
                return false;
            }

            foreach ($searchPathParts as $part) {
                if ($part !== 'public' && $part !== '$user') {
                    $this->components->error(sprintf(
                        'Fail-Closed Abort: Unsafe search path element detected [%s] in [%s]. Aborting.',
                        $part,
                        $actualSearchPath
                    ));
                    return false;
                }
            }

            // Verify Effective Schema: MUST be exactly 'public'
            if ($effectiveSchema === '') {
                $this->components->error('Fail-Closed Abort: Failed to determine PostgreSQL effective schema (current_schema returned empty/null). Aborting.');
                return false;
            }

            if ($effectiveSchema !== self::EXPECTED_SCHEMA) {
                $this->components->error(sprintf(
                    'Fail-Closed Abort: Effective migration schema is [%s], expected exactly [%s]. If a user schema exists, it must not take precedence over public. Aborting.',
                    $effectiveSchema,
                    self::EXPECTED_SCHEMA
                ));
                return false;
            }

            // Verify current_schemas(false): ensure user schema does not exist and create ambiguity
            if (isset($session->effective_schemas)) {
                $rawSchemas = $session->effective_schemas;
                if (is_string($rawSchemas)) {
                    $trimmed = trim($rawSchemas, '{}');
                    $resolvedSchemas = $trimmed === '' ? [] : array_map(fn ($s) => trim(str_replace('"', '', $s)), explode(',', $trimmed));
                } elseif (is_array($rawSchemas)) {
                    $resolvedSchemas = $rawSchemas;
                } else {
                    $resolvedSchemas = [];
                }

                if (! empty($resolvedSchemas) && ($resolvedSchemas[0] ?? '') !== self::EXPECTED_SCHEMA) {
                    $this->components->error(sprintf(
                        'Fail-Closed Abort: Primary resolved schema in current_schemas(false) is [%s], expected [%s]. Aborting.',
                        $resolvedSchemas[0] ?? 'none',
                        self::EXPECTED_SCHEMA
                    ));
                    return false;
                }

                if (in_array($actualUser, $resolvedSchemas, true)) {
                    $this->components->error(sprintf(
                        'Fail-Closed Abort: User schema [%s] exists in PostgreSQL and takes precedence or creates ambiguity over public. Aborting.',
                        $actualUser
                    ));
                    return false;
                }
            }

            // B. First-Run Schema Cleanliness: Verify public schema has no tables, views, sequences, routines, or migrations table
            $objects = $connection->selectOne(
                "SELECT 
                    (SELECT count(*)::int FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE') AS tables_count,
                    (SELECT count(*)::int FROM information_schema.views WHERE table_schema = 'public') AS views_count,
                    (SELECT count(*)::int FROM information_schema.sequences WHERE sequence_schema = 'public') AS sequences_count,
                    (SELECT count(*)::int FROM information_schema.routines WHERE routine_schema = 'public') AS routines_count,
                    (SELECT to_regclass('public.migrations') IS NOT NULL) AS has_migrations_table"
            );

            if (! $objects) {
                $this->components->error('Fail-Closed Abort: Failed to retrieve schema object counts from PostgreSQL.');
                return false;
            }

            $tablesCount = (int) ($objects->tables_count ?? 0);
            $viewsCount = (int) ($objects->views_count ?? 0);
            $sequencesCount = (int) ($objects->sequences_count ?? 0);
            $routinesCount = (int) ($objects->routines_count ?? 0);
            $hasMigrationsTable = (bool) ($objects->has_migrations_table ?? false);

            if ($tablesCount !== 0 || $viewsCount !== 0 || $sequencesCount !== 0 || $routinesCount !== 0 || $hasMigrationsTable) {
                $this->components->error(sprintf(
                    'Fail-Closed Abort: First-run mode requires public schema to be clean. Found: tables=%d, views=%d, sequences=%d, routines=%d, migrations_table=%s.',
                    $tablesCount,
                    $viewsCount,
                    $sequencesCount,
                    $routinesCount,
                    $hasMigrationsTable ? 'true' : 'false'
                ));
                return false;
            }

            // C. Read-Only Privilege Verification
            $privileges = $connection->selectOne(
                "SELECT 
                    has_database_privilege(current_user, current_database(), 'CONNECT') AS can_connect,
                    has_schema_privilege(current_user, 'public', 'USAGE') AS can_use_schema,
                    has_schema_privilege(current_user, 'public', 'CREATE') AS can_create_in_schema"
            );

            if (! $privileges || ! $privileges->can_connect || ! $privileges->can_use_schema || ! $privileges->can_create_in_schema) {
                $this->components->error(
                    'Fail-Closed Abort: Test runner user lacks required DDL privileges (CONNECT, USAGE, CREATE on public schema).'
                );
                return false;
            }

            $this->components->twoColumnDetail(
                'Live Session Identity (school_test_runner@127.0.0.1:5432/school_platform_test)',
                '<fg=green;options=bold>VERIFIED</>'
            );
            $this->components->twoColumnDetail('Effective Schema (public)', '<fg=green;options=bold>VERIFIED</>');
            $this->components->twoColumnDetail('Schema Cleanliness (0 pre-existing objects in public)', '<fg=green;options=bold>VERIFIED</>');
            $this->components->twoColumnDetail('DDL Privileges (CONNECT, USAGE, CREATE on public)', '<fg=green;options=bold>VERIFIED</>');

            return true;
        } catch (Throwable $e) {
            $sanitizedMessage = preg_replace('/password=[^;\s&]+/i', 'password=***', $e->getMessage());
            $this->components->error('Fail-Closed Abort: Exception during live session verification: ' . $sanitizedMessage);
            return false;
        }
    }

    /**
     * Retrieve the database connection instance for preflight validation.
     */
    protected function getDatabaseConnection(): ConnectionInterface
    {
        return DB::connection(self::EXPECTED_DRIVER);
    }

    /**
     * Execute the native Laravel migration mechanism within the SAME application process.
     */
    public function executeGuardedMigration(): int
    {
        $this->components->info('All fail-closed safety preflight checks PASSED. Executing native migrations in-process...');

        try {
            $exitCode = $this->callNativeMigrate();

            if ($exitCode !== self::SUCCESS) {
                $this->components->error(sprintf(
                    'Migration execution returned failure exit code: [%d]. Halting immediately. NO DESTRUCTIVE RECOVERY EXECUTED.',
                    $exitCode
                ));
                return $exitCode;
            }

            $this->components->info('Migration execution completed successfully.');
            $this->displayPostMigrationSummary();

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->components->error('Migration execution threw an exception: ' . $e->getMessage());
            $this->components->warn('HALTING IMMEDIATELY. No automatic rollback or wipe executed. Surgical DBA review required.');
            return self::FAILURE;
        }
    }

    /**
     * Invoke the native Laravel migration command with explicit connection selection.
     */
    protected function callNativeMigrate(): int
    {
        return $this->call('migrate', [
            '--database' => self::EXPECTED_DRIVER,
            '--force' => true,
        ]);
    }

    /**
     * Display post-migration table count and status without destructive operations.
     */
    protected function displayPostMigrationSummary(): void
    {
        try {
            $connection = $this->getDatabaseConnection();
            $tableCountRow = $connection->selectOne(
                "SELECT count(*)::int AS tbl_count 
                 FROM information_schema.tables 
                 WHERE table_schema = 'public' 
                   AND table_type = 'BASE TABLE'"
            );
            $count = (int) ($tableCountRow->tbl_count ?? 0);

            $this->components->twoColumnDetail('Post-Migration Table Count (Expected: 29)', "<fg=cyan;options=bold>{$count} tables</>");
        } catch (Throwable $e) {
            // Post-migration summary failure does not affect successful migration result
            $this->components->warn('Could not retrieve post-migration summary: ' . $e->getMessage());
        }
    }
}
