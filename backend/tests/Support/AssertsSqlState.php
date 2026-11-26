<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use PDOException;
use PHPUnit\Framework\AssertionFailedError;
use Throwable;

/**
 * Asserts that a statement is rejected by the database itself. The statement runs inside a savepoint, so the test's
 * transaction stays usable afterwards.
 */
trait AssertsSqlState
{
    protected function assertSqlState(string $expectedState, callable $statement, ?string $constraint = null): void
    {
        $savepoint = 'sp_'.bin2hex(random_bytes(6));
        DB::statement("SAVEPOINT {$savepoint}");
        try {
            $statement();
        } catch (AssertionFailedError $failure) {
            throw $failure;
        } catch (Throwable $exception) {
            DB::statement("ROLLBACK TO SAVEPOINT {$savepoint}");
            $pdo = $exception instanceof PDOException ? $exception : $exception->getPrevious();
            $state = $pdo instanceof PDOException ? (string) ($pdo->errorInfo[0] ?? $pdo->getCode()) : (string) $exception->getCode();
            $this->assertSame($expectedState, $state, $exception->getMessage());
            if ($constraint !== null) {
                $this->assertStringContainsString($constraint, $exception->getMessage());
            }

            return;
        }
        DB::statement("RELEASE SAVEPOINT {$savepoint}");
        $this->fail("The database accepted a statement that must fail with SQLSTATE {$expectedState}.");
    }
}
