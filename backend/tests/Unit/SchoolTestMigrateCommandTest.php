<?php

namespace Tests\Unit;

use App\Console\Commands\SchoolTestMigrateCommand;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Console\View\Components\Factory as ViewComponentsFactory;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migrator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

class FakeApplication
{
    public string $env = 'testing';
    public bool $isCached = false;
    public string $migrationsPath = '';
    public array $bindings = [];

    public function environment(): string
    {
        return $this->env;
    }

    public function configurationIsCached(): bool
    {
        return $this->isCached;
    }

    public function runningUnitTests(): bool
    {
        return true;
    }

    public function call($callback, array $parameters = [])
    {
        if (is_array($callback)) {
            [$target, $method] = $callback;
            return $target->$method(...$parameters);
        }

        return $callback(...$parameters);
    }

    public function databasePath(string $path = ''): string
    {
        return $this->migrationsPath;
    }

    public function make(string $abstract, array $parameters = [])
    {
        if ($abstract === OutputStyle::class) {
            $in = $parameters['input'] ?? new ArrayInput([]);
            $out = $parameters['output'] ?? new BufferedOutput();
            return new OutputStyle($in, $out);
        }

        if ($abstract === ViewComponentsFactory::class) {
            $output = $parameters['output'] ?? new OutputStyle(new ArrayInput([]), new BufferedOutput());
            return new ViewComponentsFactory($output);
        }

        return $this->bindings[$abstract] ?? null;
    }
}

class TestableSchoolTestMigrateCommand extends SchoolTestMigrateCommand
{
    public int $nativeMigrateCallCount = 0;
    public ?ConnectionInterface $injectedConnection = null;
    public ?bool $interactiveConfirmResult = null;
    public ArrayInput $testInput;
    public BufferedOutput $testOutput;

    protected function getDatabaseConnection(): ConnectionInterface
    {
        if ($this->injectedConnection !== null) {
            return $this->injectedConnection;
        }

        return parent::getDatabaseConnection();
    }

    protected function callNativeMigrate(): int
    {
        $this->nativeMigrateCallCount++;
        return self::SUCCESS;
    }

    public function confirm($question, $default = false)
    {
        if ($this->interactiveConfirmResult !== null) {
            return $this->interactiveConfirmResult;
        }

        return parent::confirm($question, $default);
    }

    public function executeCommand(): int
    {
        return $this->run($this->testInput, $this->testOutput);
    }
}

class SchoolTestMigrateCommandTest extends TestCase
{
    protected string $approvedMigrationsDir;

    protected function setUp(): void
    {
        parent::setUp();

        // The command guards an exact allowlist of the 16 initial migrations. Later migrations are applied by
        // school:test-migrate-incremental, so simulate the approved directory instead of scanning the real one.
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'school_test_migrate_' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        foreach (SchoolTestMigrateCommand::EXPECTED_MIGRATION_FILES as $file) {
            touch($directory . DIRECTORY_SEPARATOR . $file);
        }
        $this->approvedMigrationsDir = realpath($directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->approvedMigrationsDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->approvedMigrationsDir);

        parent::tearDown();
    }

    /**
     * Helper to construct a fully configured valid test command.
     */
    protected function createValidCommand(
        array $envOverrides = [],
        array $configOverrides = [],
        bool $configCached = false,
        ?object $sessionData = null,
        ?object $schemaData = null,
        ?object $privilegeData = null,
        ?Throwable $connectionException = null,
        array $migratorPaths = [],
        ?array $discoveredMigrations = null,
        bool $force = true,
        ?bool $interactiveConfirm = null
    ): TestableSchoolTestMigrateCommand {
        $app = new FakeApplication();
        $app->env = $envOverrides['APP_ENV'] ?? 'testing';
        $app->isCached = $configCached;
        $app->migrationsPath = $this->approvedMigrationsDir;

        $config = $this->createStub(ConfigRepository::class);
        $migrator = $this->createStub(Migrator::class);
        $connection = $this->createStub(ConnectionInterface::class);

        // Bind dependencies into FakeApplication
        $app->bindings['config'] = $config;
        $app->bindings['migrator'] = $migrator;

        // Config Mocking
        $defaultConn = $configOverrides['database.default'] ?? 'pgsql';
        $config->method('get')->willReturnCallback(function (string $key, $default = null) use ($defaultConn, $configOverrides) {
            if ($key === 'database.default') {
                return $defaultConn;
            }

            if ($key === "database.connections.{$defaultConn}") {
                $basePgsql = [
                    'driver' => 'pgsql',
                    'host' => '127.0.0.1',
                    'port' => 5432,
                    'database' => 'school_platform_test',
                    'username' => 'school_test_runner',
                    'url' => null,
                ];

                return array_merge($basePgsql, $configOverrides["database.connections.{$defaultConn}"] ?? []);
            }

            return $default;
        });

        // Migrator Mocking
        $migrator->method('paths')->willReturn($migratorPaths);

        $files = $discoveredMigrations;
        if ($files === null) {
            $files = [];
            foreach (SchoolTestMigrateCommand::EXPECTED_MIGRATION_FILES as $f) {
                $files[$f] = $this->approvedMigrationsDir . DIRECTORY_SEPARATOR . $f;
            }
        }
        $migrator->method('getMigrationFiles')->willReturn($files);

        // Connection Mocking
        $session = $sessionData ?? (object) [
            'db' => 'school_platform_test',
            'usr' => 'school_test_runner',
            'port' => 5432,
            'search_path' => 'public',
            'effective_schema' => 'public',
            'effective_schemas' => '{public}',
        ];

        $schema = $schemaData ?? (object) [
            'tables_count' => 0,
            'views_count' => 0,
            'sequences_count' => 0,
            'routines_count' => 0,
            'has_migrations_table' => false,
        ];

        $privileges = $privilegeData ?? (object) [
            'can_connect' => true,
            'can_use_schema' => true,
            'can_create_in_schema' => true,
        ];

        $connection->method('selectOne')->willReturnCallback(function (string $query) use ($session, $schema, $privileges, $connectionException) {
            if ($connectionException !== null) {
                throw $connectionException;
            }

            if (str_contains($query, 'has_database_privilege')) {
                return $privileges;
            }

            if (str_contains($query, 'current_database()')) {
                return $session;
            }

            if (str_contains($query, 'tables_count')) {
                return $schema;
            }

            if (str_contains($query, 'tbl_count')) {
                return (object) ['tbl_count' => 29];
            }

            return null;
        });

        // Command Instantiation and Setup
        $command = new TestableSchoolTestMigrateCommand();
        $command->setLaravel($app);
        $command->injectedConnection = $connection;
        $command->interactiveConfirmResult = $interactiveConfirm;

        $inputOptions = [];
        if ($force) {
            $inputOptions['--force'] = true;
        }

        $command->testInput = new ArrayInput($inputOptions, $command->getDefinition());
        $command->testOutput = new BufferedOutput();

        return $command;
    }

    /**
     * 1. Negative Case: Wrong APP_ENV.
     */
    public function test_fails_closed_when_app_env_is_not_testing(): void
    {
        $command = $this->createValidCommand(envOverrides: ['APP_ENV' => 'production']);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 2. Negative Case: Wrong database name.
     */
    public function test_fails_closed_when_database_name_is_wrong(): void
    {
        $command = $this->createValidCommand(configOverrides: [
            'database.connections.pgsql' => ['database' => 'school_platform_dev'],
        ]);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 3. Negative Case: Wrong database port.
     */
    public function test_fails_closed_when_database_port_is_wrong(): void
    {
        $command = $this->createValidCommand(configOverrides: [
            'database.connections.pgsql' => ['port' => 5433],
        ]);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 4. Negative Case: Wrong configured username.
     */
    public function test_fails_closed_when_configured_username_is_wrong(): void
    {
        $command = $this->createValidCommand(configOverrides: [
            'database.connections.pgsql' => ['username' => 'school_dev_app'],
        ]);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 5. Negative Case: Wrong database driver.
     */
    public function test_fails_closed_when_database_driver_is_wrong(): void
    {
        $command = $this->createValidCommand(configOverrides: [
            'database.default' => 'mysql',
            'database.connections.mysql' => ['driver' => 'mysql'],
        ]);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 6. Negative Case: Configuration cache present.
     */
    public function test_fails_closed_when_configuration_cache_is_present(): void
    {
        $command = $this->createValidCommand(configCached: true);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 7. Negative Case: Connection URL override.
     */
    public function test_fails_closed_when_connection_url_override_is_configured(): void
    {
        $command = $this->createValidCommand(configOverrides: [
            'database.connections.pgsql' => ['url' => 'postgresql://user:pass@127.0.0.1:5432/db'],
        ]);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 8. Negative Case: Missing expected migration.
     */
    public function test_fails_closed_when_expected_migration_is_missing(): void
    {
        // 15 files instead of 16
        $subset = [];
        $files = SchoolTestMigrateCommand::EXPECTED_MIGRATION_FILES;
        array_pop($files);

        foreach ($files as $f) {
            $subset[$f] = $this->approvedMigrationsDir . DIRECTORY_SEPARATOR . $f;
        }

        $command = $this->createValidCommand(discoveredMigrations: $subset);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 9. Negative Case: Unexpected extra migration.
     */
    public function test_fails_closed_when_unexpected_extra_migration_is_discovered(): void
    {
        $extra = [];
        foreach (SchoolTestMigrateCommand::EXPECTED_MIGRATION_FILES as $f) {
            $extra[$f] = $this->approvedMigrationsDir . DIRECTORY_SEPARATOR . $f;
        }
        $extra['9999_99_99_999999_unexpected_migration.php'] = '/path/to/unexpected.php';

        $command = $this->createValidCommand(discoveredMigrations: $extra);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 10. Negative Case: Unexpected migration path.
     */
    public function test_fails_closed_when_unapproved_migrator_path_is_registered(): void
    {
        $command = $this->createValidCommand(migratorPaths: ['/vendor/package/unauthorized_migrations']);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 11. Negative Case: Actual database identity mismatch.
     */
    public function test_fails_closed_when_actual_database_identity_mismatches(): void
    {
        $wrongSession = (object) [
            'db' => 'school_platform_dev',
            'usr' => 'school_test_runner',
            'port' => 5432,
            'search_path' => 'public',
        ];

        $command = $this->createValidCommand(sessionData: $wrongSession);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 12. Negative Case: Actual session user mismatch.
     */
    public function test_fails_closed_when_actual_session_user_mismatches(): void
    {
        $wrongSession = (object) [
            'db' => 'school_platform_test',
            'usr' => 'postgres',
            'port' => 5432,
            'search_path' => 'public',
        ];

        $command = $this->createValidCommand(sessionData: $wrongSession);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 13. Negative Case: Actual server port mismatch.
     */
    public function test_fails_closed_when_actual_server_port_mismatches(): void
    {
        $wrongSession = (object) [
            'db' => 'school_platform_test',
            'usr' => 'school_test_runner',
            'port' => 5433, // forbidden cluster port
            'search_path' => 'public',
        ];

        $command = $this->createValidCommand(sessionData: $wrongSession);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 14. Negative Case: Connection or preflight query failure.
     */
    public function test_fails_closed_when_connection_or_preflight_query_fails(): void
    {
        $command = $this->createValidCommand(connectionException: new Exception('Connection refused'));
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 15. Negative Case: Nonempty target schema (tables present).
     */
    public function test_fails_closed_when_target_schema_is_not_empty(): void
    {
        $dirtySchema = (object) [
            'tables_count' => 1, // dirty table present
            'views_count' => 0,
            'sequences_count' => 0,
            'routines_count' => 0,
            'has_migrations_table' => false,
        ];

        $command = $this->createValidCommand(schemaData: $dirtySchema);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 16. Negative Case: Insufficient DDL permissions.
     */
    public function test_fails_closed_when_test_runner_lacks_ddl_privileges(): void
    {
        $deniedPrivileges = (object) [
            'can_connect' => true,
            'can_use_schema' => true,
            'can_create_in_schema' => false, // missing CREATE permission
        ];

        $command = $this->createValidCommand(privilegeData: $deniedPrivileges);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 17. Negative Case: Missing user confirmation.
     */
    public function test_fails_closed_when_user_confirmation_is_declined(): void
    {
        $command = $this->createValidCommand(force: false, interactiveConfirm: false);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 18. Negative Case: Unsafe schema search path.
     */
    public function test_fails_closed_when_search_path_is_unsafe(): void
    {
        $unsafeSearchPathSession = (object) [
            'db' => 'school_platform_test',
            'usr' => 'school_test_runner',
            'port' => 5432,
            'search_path' => 'public, unauthorized_custom_schema',
        ];

        $command = $this->createValidCommand(sessionData: $unsafeSearchPathSession);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 19. Positive Case: Fully valid simulated scenario invokes native migrate command once.
     */
    public function test_succeeds_and_invokes_native_migrate_once_when_all_guards_pass(): void
    {
        $command = $this->createValidCommand(force: true);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(1, $command->nativeMigrateCallCount);
    }

    /**
     * 20. Positive Case: Safe public-only search path.
     */
    public function test_succeeds_when_search_path_is_safe_public_only(): void
    {
        $session = (object) [
            'db' => 'school_platform_test',
            'usr' => 'school_test_runner',
            'port' => 5432,
            'search_path' => 'public',
            'effective_schema' => 'public',
            'effective_schemas' => '{public}',
        ];

        $command = $this->createValidCommand(sessionData: $session, force: true);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(1, $command->nativeMigrateCallCount);
    }

    /**
     * 21. Positive Case: Safe default "$user", public path when effective schema is public.
     */
    public function test_succeeds_when_search_path_is_user_public_and_effective_schema_is_public(): void
    {
        $session = (object) [
            'db' => 'school_platform_test',
            'usr' => 'school_test_runner',
            'port' => 5432,
            'search_path' => '"$user", public',
            'effective_schema' => 'public',
            'effective_schemas' => '{public}',
        ];

        $command = $this->createValidCommand(sessionData: $session, force: true);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(1, $command->nativeMigrateCallCount);
    }

    /**
     * 22. Negative Case: Unsafe "$user" schema exists and takes precedence over public.
     */
    public function test_fails_closed_when_user_schema_exists_and_takes_precedence_over_public(): void
    {
        $session = (object) [
            'db' => 'school_platform_test',
            'usr' => 'school_test_runner',
            'port' => 5432,
            'search_path' => '"$user", public',
            'effective_schema' => 'school_test_runner', // Precedence taken by user schema!
            'effective_schemas' => '{school_test_runner,public}',
        ];

        $command = $this->createValidCommand(sessionData: $session, force: true);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 23. Negative Case: Failed or missing effective-schema query (null or empty).
     */
    public function test_fails_closed_when_effective_schema_query_returns_null_or_empty(): void
    {
        $session = (object) [
            'db' => 'school_platform_test',
            'usr' => 'school_test_runner',
            'port' => 5432,
            'search_path' => 'public',
            'effective_schema' => null,
            'effective_schemas' => null,
        ];

        $command = $this->createValidCommand(sessionData: $session, force: true);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 24. Negative Case: Unsafe user schema resolved in current_schemas(false) creates ambiguity.
     */
    public function test_fails_closed_when_user_schema_is_present_in_current_schemas(): void
    {
        $session = (object) [
            'db' => 'school_platform_test',
            'usr' => 'school_test_runner',
            'port' => 5432,
            'search_path' => '"$user", public',
            'effective_schema' => 'public',
            'effective_schemas' => '{school_test_runner,public}', // user schema exists!
        ];

        $command = $this->createValidCommand(sessionData: $session, force: true);
        $exitCode = $command->executeCommand();

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(0, $command->nativeMigrateCallCount);
    }

    /**
     * 25. Baseline Constants Integrity.
     */
    public function test_expected_baseline_constants(): void
    {
        $this->assertSame('testing', SchoolTestMigrateCommand::EXPECTED_ENV);
        $this->assertSame('pgsql', SchoolTestMigrateCommand::EXPECTED_DRIVER);
        $this->assertSame('127.0.0.1', SchoolTestMigrateCommand::EXPECTED_HOST);
        $this->assertSame(5432, SchoolTestMigrateCommand::EXPECTED_PORT);
        $this->assertSame('school_platform_test', SchoolTestMigrateCommand::EXPECTED_DATABASE);
        $this->assertSame('school_test_runner', SchoolTestMigrateCommand::EXPECTED_USERNAME);
        $this->assertSame('public', SchoolTestMigrateCommand::EXPECTED_SCHEMA);
        $this->assertCount(16, SchoolTestMigrateCommand::EXPECTED_MIGRATION_FILES);
    }

    /**
     * 26. Baseline Migration Files On Disk.
     */
    public function test_expected_migration_files_exist_on_disk(): void
    {
        $migrationsDir = realpath(__DIR__ . '/../../database/migrations');
        $this->assertNotFalse($migrationsDir, 'Migrations directory must exist.');

        foreach (SchoolTestMigrateCommand::EXPECTED_MIGRATION_FILES as $file) {
            $path = $migrationsDir . DIRECTORY_SEPARATOR . $file;
            $this->assertFileExists($path, "Migration file [{$file}] must exist on disk.");
        }
    }
}
