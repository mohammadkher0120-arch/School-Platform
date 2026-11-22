<?php

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Throwable;

class DatabaseSafetyGuard
{
    /**
     * Expected safe testing identity constants.
     */
    public const EXPECTED_ENV = 'testing';
    public const EXPECTED_DRIVER = 'pgsql';
    public const EXPECTED_HOST = '127.0.0.1';
    public const EXPECTED_PORT = 5432;
    public const EXPECTED_DATABASE = 'school_platform_test';
    public const EXPECTED_USERNAME = 'school_test_runner';

    /**
     * Tracks whether safety validation has passed in the current process.
     */
    protected static bool $verified = false;

    /**
     * Enforce fail-closed testing database safety.
     *
     * @param  \Illuminate\Contracts\Foundation\Application  $app
     * @param  bool  $force
     * @return void
     *
     * @throws \Tests\Support\DatabaseSafetyException
     */
    public static function check(Application $app, bool $force = false): void
    {
        if (static::$verified && ! $force) {
            return;
        }

        // 1. Validate application environment
        static::validateEnvironment($app->environment());

        // 2. Validate configuration cache state
        if ($app->configurationIsCached()) {
            throw new DatabaseSafetyException(
                'Safety Guard Violation: Configuration caching must be disabled in the testing environment.'
            );
        }

        // 3. Validate resolved database configuration
        $config = $app->make('config');
        $defaultConn = (string) $config->get('database.default');
        if ($defaultConn !== static::EXPECTED_DRIVER) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Default database connection must be '%s', but detected: '%s'.", static::EXPECTED_DRIVER, $defaultConn)
            );
        }

        $connConfig = $config->get("database.connections.{$defaultConn}", []);
        static::validateConfiguration($connConfig);

        // 4. Validate live PostgreSQL session identity via read-only SQL query
        static::validateLiveSession($app, $defaultConn);

        static::$verified = true;
    }

    /**
     * Validate the active application environment.
     *
     * @param  string  $environment
     * @return void
     *
     * @throws \Tests\Support\DatabaseSafetyException
     */
    public static function validateEnvironment(string $environment): void
    {
        if ($environment !== static::EXPECTED_ENV) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Environment must be exactly '%s', but detected: '%s'.", static::EXPECTED_ENV, $environment)
            );
        }
    }

    /**
     * Validate the connection configuration array.
     *
     * @param  array  $connConfig
     * @return void
     *
     * @throws \Tests\Support\DatabaseSafetyException
     */
    public static function validateConfiguration(array $connConfig): void
    {
        // Reject DB_URL overrides
        if (! empty($connConfig['url'])) {
            throw new DatabaseSafetyException(
                'Safety Guard Violation: Database URL override (DB_URL) must not be configured in the testing environment.'
            );
        }

        $driver = $connConfig['driver'] ?? null;
        if ($driver !== static::EXPECTED_DRIVER) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Database driver must be '%s', but detected: '%s'.", static::EXPECTED_DRIVER, (string) $driver)
            );
        }

        $host = $connConfig['host'] ?? null;
        if ($host !== static::EXPECTED_HOST) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Database host must be '%s', but detected: '%s'.", static::EXPECTED_HOST, (string) $host)
            );
        }

        $port = isset($connConfig['port']) ? (int) $connConfig['port'] : null;
        if ($port !== static::EXPECTED_PORT) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Database port must be %d, but detected: %s.", static::EXPECTED_PORT, var_export($port, true))
            );
        }

        $database = $connConfig['database'] ?? null;
        if ($database !== static::EXPECTED_DATABASE) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Database name must be exactly '%s', but detected: '%s'.", static::EXPECTED_DATABASE, (string) $database)
            );
        }

        $username = $connConfig['username'] ?? null;
        if ($username !== static::EXPECTED_USERNAME) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Database username must be exactly '%s', but detected: '%s'.", static::EXPECTED_USERNAME, (string) $username)
            );
        }
    }

    /**
     * Validate actual live PostgreSQL session identity.
     *
     * @param  \Illuminate\Contracts\Foundation\Application  $app
     * @param  string  $connectionName
     * @return void
     *
     * @throws \Tests\Support\DatabaseSafetyException
     */
    public static function validateLiveSession(Application $app, string $connectionName): void
    {
        try {
            /** @var \Illuminate\Database\ConnectionInterface $connection */
            $connection = $app->make('db')->connection($connectionName);
            $session = $connection->selectOne('SELECT current_database() AS db, current_user AS usr, inet_server_port() AS port');
        } catch (Throwable $e) {
            // Strip any potential sensitive details from exception message
            $sanitizedMessage = preg_replace('/password=[^;\s&]+/i', 'password=***', $e->getMessage());
            throw new DatabaseSafetyException(
                'Safety Guard Violation: Failed to authenticate or establish connection: ' . $sanitizedMessage,
                0,
                $e
            );
        }

        if (! $session) {
            throw new DatabaseSafetyException(
                'Safety Guard Violation: Failed to retrieve active session identity from PostgreSQL.'
            );
        }

        $actualDb = (string) ($session->db ?? '');
        $actualUser = (string) ($session->usr ?? '');
        $actualPort = (int) ($session->port ?? 0);

        static::validateSessionIdentity($actualDb, $actualUser, $actualPort);
    }

    /**
     * Validate session identity values.
     *
     * @param  string  $actualDb
     * @param  string  $actualUser
     * @param  int  $actualPort
     * @return void
     *
     * @throws \Tests\Support\DatabaseSafetyException
     */
    public static function validateSessionIdentity(string $actualDb, string $actualUser, int $actualPort): void
    {
        if ($actualDb !== static::EXPECTED_DATABASE) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Active session database is '%s', expected '%s'.", $actualDb, static::EXPECTED_DATABASE)
            );
        }

        if ($actualUser !== static::EXPECTED_USERNAME) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Active session user is '%s', expected '%s'.", $actualUser, static::EXPECTED_USERNAME)
            );
        }

        if ($actualPort !== static::EXPECTED_PORT) {
            throw new DatabaseSafetyException(
                sprintf("Safety Guard Violation: Active session port is %d, expected %d.", $actualPort, static::EXPECTED_PORT)
            );
        }
    }

    /**
     * Reset verification state (used by isolated negative tests).
     *
     * @return void
     */
    public static function resetState(): void
    {
        static::$verified = false;
    }
}
