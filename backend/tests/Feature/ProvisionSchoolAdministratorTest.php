<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Mockery;
use RuntimeException;
use Tests\Support\DatabaseSafetyGuard;
use Tests\TestCase;

class ProvisionSchoolAdministratorTest extends TestCase
{
    use DatabaseTransactions;

    private const NAME = 'School Administrator Test';

    private const EMAIL = 'first-administrator@example.test';

    private const PASSWORD = 'provisioning-test-password-42';

    public function test_it_provisions_a_hashed_email_account_with_the_system_administrator_role(): void
    {
        $this->answerProvisioningPrompts()
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('The initial school administrator was provisioned.')
            ->assertSuccessful()
            ->run();

        $user = User::query()->sole();
        $role = DB::table('public.roles')->sole();

        $this->assertSame(self::NAME, $user->name);
        $this->assertSame(self::EMAIL, $user->email);
        $this->assertNotSame(self::PASSWORD, $user->getAuthPassword());
        $this->assertTrue(Hash::check(self::PASSWORD, $user->getAuthPassword()));
        $this->assertTrue(Auth::guard('web')->validate(['email' => self::EMAIL, 'password' => self::PASSWORD]));
        $this->assertSame('school_admin', $role->name);
        $this->assertTrue($role->is_system);
        $this->assertDatabaseCount('role_user', 1);
        $this->assertDatabaseHas('role_user', ['role_id' => $role->id, 'user_id' => $user->id]);
        $this->assertDatabaseCount('permission_role', 0);
    }

    public function test_it_reuses_an_unassigned_system_administrator_role_without_grants(): void
    {
        $roleId = DB::table('public.roles')->insertGetId([
            'name' => 'school_admin',
            'display_name_ar' => 'مدير المدرسة',
            'is_system' => true,
        ]);

        $this->answerProvisioningPrompts()->assertSuccessful()->run();

        $this->assertDatabaseCount('roles', 1);
        $this->assertDatabaseHas('role_user', ['role_id' => $roleId, 'user_id' => User::query()->sole()->id]);
    }

    public function test_it_refuses_a_second_initial_administrator(): void
    {
        $this->answerProvisioningPrompts()->assertSuccessful()->run();

        $this->answerProvisioningPrompts(email: 'second-administrator@example.test')
            ->expectsOutput('An initial school administrator already exists.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('roles', 1);
        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_it_preserves_an_existing_account_and_refuses_to_reuse_its_email(): void
    {
        $user = User::query()->create(['name' => 'Existing account', 'email' => self::EMAIL, 'password' => 'existing-account-test-password']);
        $originalHash = $user->getAuthPassword();

        $this->answerProvisioningPrompts()
            ->expectsOutput('Existing accounts or role assignments prevent first-time provisioning.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertSame($originalHash, $user->fresh()->getAuthPassword());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('roles', 0);
        $this->assertDatabaseCount('role_user', 0);
    }

    public function test_it_refuses_an_ambiguous_existing_administrator_role(): void
    {
        DB::table('public.roles')->insert([
            'name' => 'school_admin',
            'display_name_ar' => 'مدير المدرسة',
            'is_system' => false,
        ]);

        $this->answerProvisioningPrompts()
            ->expectsOutput('The existing school_admin role is in an ambiguous state.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('role_user', 0);
        $this->assertDatabaseHas('roles', ['name' => 'school_admin', 'is_system' => false]);
    }

    public function test_it_refuses_an_unassigned_administrator_role_with_existing_grants(): void
    {
        $roleId = DB::table('public.roles')->insertGetId([
            'name' => 'school_admin',
            'display_name_ar' => 'مدير المدرسة',
            'is_system' => true,
        ]);
        $permissionId = DB::table('public.permissions')->insertGetId([
            'name' => 'test.existing-grant',
            'group' => 'test',
            'display_name_ar' => 'صلاحية اختبار',
        ]);
        DB::table('public.permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);

        $this->answerProvisioningPrompts()
            ->expectsOutput('The existing school_admin role is in an ambiguous state.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('role_user', 0);
        $this->assertDatabaseHas('permission_role', ['role_id' => $roleId, 'permission_id' => $permissionId]);
    }

    public function test_it_refuses_when_the_operator_declines_confirmation(): void
    {
        $this->command()
            ->expectsQuestion('Administrator name', self::NAME)
            ->expectsQuestion('Administrator email', self::EMAIL)
            ->expectsConfirmation('Provision the first school administrator in school_platform_test?', 'no')
            ->expectsOutput('Administrator provisioning was not confirmed.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertNoAdministratorWasWritten();
    }

    public function test_it_rejects_invalid_email(): void
    {
        $this->command()
            ->expectsQuestion('Administrator name', self::NAME)
            ->expectsQuestion('Administrator email', 'invalid-email')
            ->expectsOutput('Enter a valid administrator name and email address.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertNoAdministratorWasWritten();
    }

    public function test_it_rejects_a_password_outside_the_policy(): void
    {
        $this->answerProvisioningPrompts(password: 'short')
            ->expectsOutput('Use a password of at least 15 characters and at most 72 bytes without control characters.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertNoAdministratorWasWritten();
    }

    public function test_it_rejects_a_mismatched_password_confirmation(): void
    {
        $this->answerProvisioningPrompts(confirmation: 'different-password-confirmation')
            ->expectsOutput('Password confirmation does not match.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertNoAdministratorWasWritten();
    }

    public function test_it_rolls_back_the_account_and_role_when_assignment_fails(): void
    {
        $assignmentAttempted = false;
        DB::connection('pgsql')->beforeExecuting(function (string $query) use (&$assignmentAttempted): void {
            if (str_starts_with($query, 'insert into "public"."role_user"')) {
                $assignmentAttempted = true;
                throw new RuntimeException('Simulated role assignment failure.');
            }
        });

        $this->answerProvisioningPrompts()
            ->expectsOutput('Administrator provisioning could not be completed.')
            ->doesntExpectOutputToContain('Simulated role assignment failure')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertTrue($assignmentAttempted);
        $this->assertNoAdministratorWasWritten();
    }

    public function test_it_refuses_to_provision_while_another_postgresql_session_holds_the_lock(): void
    {
        $otherConnectionName = 'provisioning_lock_test';
        $config = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($config);
        config(["database.connections.{$otherConnectionName}" => $config]);
        $otherConnection = DB::connection($otherConnectionName);

        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $otherConnectionName);
            $otherConnection->beginTransaction();
            $otherConnection->statement('LOCK TABLE public.users IN SHARE ROW EXCLUSIVE MODE NOWAIT');

            $this->answerProvisioningPrompts()
                ->expectsOutput('The provisioning tables are locked by another session. No administrator was created.')
                ->assertExitCode(Command::FAILURE)
                ->run();
        } finally {
            if ($otherConnection->transactionLevel() > 0) {
                $otherConnection->rollBack();
            }

            DB::purge($otherConnectionName);
        }

        $this->assertNoAdministratorWasWritten();
    }

    public function test_it_requires_interactive_mode(): void
    {
        DB::shouldReceive('connection')->never();

        $this->command(['--no-interaction' => true])
            ->expectsOutput('Provisioning requires interactive confirmation and hidden password prompts.')
            ->assertExitCode(Command::FAILURE)
            ->run();
    }

    public function test_it_rejects_missing_or_mismatched_target_options_before_resolving_a_connection(): void
    {
        DB::shouldReceive('connection')->never();

        foreach ([
            ['--connection' => null],
            ['--connection' => 'sqlite'],
            ['--expected-database' => null],
            ['--expected-database' => 'unexpected_database'],
        ] as $options) {
            $this->command($options)
                ->expectsOutput('Select --connection=pgsql and supply the exact configured database with --expected-database.')
                ->assertExitCode(Command::FAILURE)
                ->run();
        }
    }

    public function test_it_rejects_url_overrides_and_unapproved_ports_before_resolving_a_connection(): void
    {
        DB::shouldReceive('connection')->never();

        config(['database.connections.pgsql.url' => 'postgresql://127.0.0.1/school_platform_test']);
        $this->command()->assertExitCode(Command::FAILURE)->run();

        config(['database.connections.pgsql.url' => null, 'database.connections.pgsql.port' => 5433]);
        $this->command()->assertExitCode(Command::FAILURE)->run();
    }

    public function test_it_rejects_an_unexpected_live_database_identity_without_asking_questions(): void
    {
        $config = config('database.connections.pgsql');
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->withNoArgs()->once()->andReturn($config);
        $connection->shouldReceive('getConfig')->with('host')->once()->andReturn($config['host']);
        $connection->shouldReceive('selectOne')
            ->once()
            ->withArgs(fn (string $sql, array $bindings, bool $useReadPdo) => str_contains($sql, 'current_database()') && ! $useReadPdo)
            ->andReturn((object) ['db' => 'unexpected_database']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->command()
            ->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)
            ->run();
    }

    private function command(array $options = []): PendingCommand
    {
        return $this->artisan('school:provision-admin', array_replace([
            '--connection' => 'pgsql',
            '--expected-database' => DatabaseSafetyGuard::EXPECTED_DATABASE,
        ], $options));
    }

    private function answerProvisioningPrompts(
        string $email = self::EMAIL,
        string $password = self::PASSWORD,
        ?string $confirmation = null,
    ): PendingCommand {
        return $this->command()
            ->expectsQuestion('Administrator name', self::NAME)
            ->expectsQuestion('Administrator email', $email)
            ->expectsConfirmation('Provision the first school administrator in school_platform_test?', 'yes')
            ->expectsQuestion('Administrator password (at least 15 characters and at most 72 bytes)', $password)
            ->expectsQuestion('Confirm administrator password', $confirmation ?? $password);
    }

    private function assertNoAdministratorWasWritten(): void
    {
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('roles', 0);
        $this->assertDatabaseCount('role_user', 0);
    }
}
