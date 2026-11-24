<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\DatabaseSafetyGuard;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class LockWaitTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_a_write_behind_a_held_lock_waits_briefly_and_then_answers_conflict(): void
    {
        config(['school_concurrency.lock_timeout' => '1s']);
        $this->actingAs($this->userWithPermissions('finance.fees.manage'), 'web');
        // A safety net: if the bound were missing, the request would give up here instead of hanging the suite.
        DB::statement("set lock_timeout = '20s'");
        $name = 'lock_wait_contention';
        $config = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($config);
        config(["database.connections.{$name}" => $config]);
        $other = DB::connection($name);

        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $name);
            $other->beginTransaction();
            $other->statement('LOCK TABLE public.fee_categories IN ACCESS EXCLUSIVE MODE NOWAIT');
            DB::statement('SAVEPOINT before_blocked_write');

            $started = microtime(true);
            $this->postJson('/api/finance/fee-categories', ['code' => 'BLOCKED', 'name_ar' => 'محجوب'])->assertConflict()
                ->assertExactJson(['message' => 'The request conflicts with another change.']);
            $elapsed = microtime(true) - $started;
            DB::statement('ROLLBACK TO SAVEPOINT before_blocked_write');

            $this->assertGreaterThan(0.9, $elapsed, 'The write must wait for the configured time first.');
            $this->assertLessThan(10, $elapsed, 'The write must not wait for the safety net.');
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }
        $this->assertSame(0, DB::table('fee_categories')->count());
    }

    public function test_the_previous_lock_timeout_returns_after_a_write_and_reads_leave_it_alone(): void
    {
        config(['school_concurrency.lock_timeout' => '2s']);
        $this->actingAs($this->userWithPermissions('finance.fees.manage', 'finance.fees.view'), 'web');
        DB::statement("set lock_timeout = '30s'");

        $this->postJson('/api/finance/fee-categories', ['code' => 'OK', 'name_ar' => 'مسموح'])->assertCreated();
        $this->assertSame('30s', DB::selectOne('show lock_timeout')->lock_timeout);

        $this->getJson('/api/finance/fee-categories')->assertOk();
        $this->assertSame('30s', DB::selectOne('show lock_timeout')->lock_timeout);
    }

    public function test_an_invalid_setting_leaves_the_database_default_untouched(): void
    {
        $this->actingAs($this->userWithPermissions('finance.fees.manage'), 'web');
        DB::statement("set lock_timeout = '30s'");

        foreach (['', "1s'; drop table users; --", 'abc', '-5s', '5 s'] as $setting) {
            config(['school_concurrency.lock_timeout' => $setting]);
            $this->postJson('/api/finance/fee-categories', ['code' => 'C'.random_int(1, 999999), 'name_ar' => 'x'])->assertCreated();
            $this->assertSame('30s', DB::selectOne('show lock_timeout')->lock_timeout);
        }
        $this->assertSame(5, DB::table('fee_categories')->count());
    }
}
