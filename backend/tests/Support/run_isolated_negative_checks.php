<?php

declare(strict_types=1);

/**
 * Isolated executable validation checks for DatabaseSafetyGuard.
 * Strictly in-memory and read-only. Does NOT execute migrations, seeders, or database writes.
 */

require_once __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Tests\Support\DatabaseSafetyException;
use Tests\Support\DatabaseSafetyGuard;

$tests = [];
$passed = 0;
$failed = 0;

$runCase = function (string $name, callable $fn, ?string $expectedExceptionMessage = null) use (&$tests, &$passed, &$failed) {
    try {
        $fn();
        if ($expectedExceptionMessage !== null) {
            $tests[] = ['name' => $name, 'status' => 'FAIL', 'reason' => 'Expected exception was NOT thrown.'];
            $failed++;
        } else {
            $tests[] = ['name' => $name, 'status' => 'PASS', 'reason' => 'Executed successfully as expected.'];
            $passed++;
        }
    } catch (DatabaseSafetyException $e) {
        if ($expectedExceptionMessage !== null) {
            if (str_contains($e->getMessage(), $expectedExceptionMessage)) {
                $tests[] = ['name' => $name, 'status' => 'PASS', 'reason' => 'Caught expected exception: '.$e->getMessage()];
                $passed++;
            } else {
                $tests[] = ['name' => $name, 'status' => 'FAIL', 'reason' => "Wrong message. Expected contains '{$expectedExceptionMessage}', got: '{$e->getMessage()}'"];
                $failed++;
            }
        } else {
            $tests[] = ['name' => $name, 'status' => 'FAIL', 'reason' => 'Unexpected DatabaseSafetyException: '.$e->getMessage()];
            $failed++;
        }
    } catch (Throwable $e) {
        $tests[] = ['name' => $name, 'status' => 'FAIL', 'reason' => 'Unexpected error: '.$e->getMessage()];
        $failed++;
    }
};

// -------------------------------------------------------------
// Base valid configuration array for testing variations
// -------------------------------------------------------------
$validConfig = [
    'driver' => 'pgsql',
    'host' => '127.0.0.1',
    'port' => 5432,
    'database' => 'school_platform_test',
    'username' => 'school_test_runner',
    'url' => null,
];

// Negative 1: APP_ENV is 'local'
$runCase('Reject APP_ENV = local', function () {
    DatabaseSafetyGuard::validateEnvironment('local');
}, "Environment must be exactly 'testing'");

// Negative 2: APP_ENV is 'production'
$runCase('Reject APP_ENV = production', function () {
    DatabaseSafetyGuard::validateEnvironment('production');
}, "Environment must be exactly 'testing'");

// Negative 3: Database is 'school_platform_dev'
$runCase('Reject database = school_platform_dev', function () use ($validConfig) {
    $cfg = $validConfig;
    $cfg['database'] = 'school_platform_dev';
    DatabaseSafetyGuard::validateConfiguration($cfg);
}, "Database name must be exactly 'school_platform_test'");

// Negative 4: Username is 'postgres' or 'school_dev_app'
$runCase('Reject username = school_dev_app', function () use ($validConfig) {
    $cfg = $validConfig;
    $cfg['username'] = 'school_dev_app';
    DatabaseSafetyGuard::validateConfiguration($cfg);
}, "Database username must be exactly 'school_test_runner'");

// Negative 5: Port is 5433 (DebtManagement test port)
$runCase('Reject port = 5433', function () use ($validConfig) {
    $cfg = $validConfig;
    $cfg['port'] = 5433;
    DatabaseSafetyGuard::validateConfiguration($cfg);
}, 'Database port must be 5432');

// Negative 6: Driver is sqlite
$runCase('Reject driver = sqlite', function () use ($validConfig) {
    $cfg = $validConfig;
    $cfg['driver'] = 'sqlite';
    DatabaseSafetyGuard::validateConfiguration($cfg);
}, "Database driver must be 'pgsql'");

// Negative 7: Host is remote / incorrect
$runCase('Reject host = 192.168.1.100', function () use ($validConfig) {
    $cfg = $validConfig;
    $cfg['host'] = '192.168.1.100';
    DatabaseSafetyGuard::validateConfiguration($cfg);
}, "Database host must be '127.0.0.1'");

// Negative 8: DB_URL override configured
$runCase('Reject DB_URL override', function () use ($validConfig) {
    $cfg = $validConfig;
    $cfg['url'] = 'postgres://user:pass@127.0.0.1:5432/school_platform_test';
    DatabaseSafetyGuard::validateConfiguration($cfg);
}, 'Database URL override (DB_URL) must not be configured');

// Negative 9: Session reports unexpected database
$runCase('Reject session reporting database = school_platform_dev', function () {
    DatabaseSafetyGuard::validateSessionIdentity('school_platform_dev', 'school_test_runner', 5432);
}, "Active session database is 'school_platform_dev'");

// Negative 10: Session reports unexpected user
$runCase('Reject session reporting user = postgres', function () {
    DatabaseSafetyGuard::validateSessionIdentity('school_platform_test', 'postgres', 5432);
}, "Active session user is 'postgres'");

// Negative 11: Session reports unexpected port
$runCase('Reject session reporting port = 5433', function () {
    DatabaseSafetyGuard::validateSessionIdentity('school_platform_test', 'school_test_runner', 5433);
}, 'Active session port is 5433');

// Positive 12: Real live session validation against PostgreSQL 18
$runCase('Pass valid live PostgreSQL session on school_platform_test', function () {
    putenv('APP_ENV=testing');
    $_ENV['APP_ENV'] = 'testing';
    $app = require __DIR__.'/../../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    DatabaseSafetyGuard::resetState();
    DatabaseSafetyGuard::check($app, true);
});

echo json_encode([
    'total' => count($tests),
    'passed' => $passed,
    'failed' => $failed,
    'results' => $tests,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
