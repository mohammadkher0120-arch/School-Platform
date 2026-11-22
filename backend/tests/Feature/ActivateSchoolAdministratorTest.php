<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\PendingCommand;
use Mockery;
use RuntimeException;
use Tests\Support\DatabaseSafetyGuard;
use Tests\TestCase;

class ActivateSchoolAdministratorTest extends TestCase
{
    use DatabaseTransactions;

    private const EMAIL = 'activation-administrator@example.test';

    private const MARKER = 'security.rbac_activation';

    private const PERMISSIONS = [
        'school.profile.view',
        'school.profile.update',
        'school.settings.view',
        'school.settings.update',
    ];

    private const CONFIRM = 'Activate the approved administrator permissions in school_platform_test?';

    private const INVALID_ADMINISTRATOR = 'Expected exactly one user assigned only to the system school_admin role.';

    private const STATE_MISMATCH = 'Existing activation state or permissions differ from the approved catalog. No permissions were changed.';

    public function test_activation_creates_the_exact_catalog_grants_and_marker_for_the_provisioned_administrator(): void
    {
        $administrator = $this->provisionAdministrator();
        $originalHash = $administrator->getAuthPassword();
        $this->assertDatabaseCount('permissions', 0);
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::PERMISSIONS[0]));

        $this->confirmActivation()
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('Initial administrator email '.self::EMAIL)
            ->expectsOutput('The initial school administrator was activated with the four approved permissions.')
            ->assertSuccessful()
            ->run();

        $role = Role::query()->sole();
        $this->assertSame('school_admin', $role->name);
        $this->assertSame($originalHash, $administrator->fresh()->getAuthPassword());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('role_user', 1);
        $this->assertDatabaseCount('permission_role', 4);
        $this->assertEqualsCanonicalizing(self::PERMISSIONS, $role->permissions()->pluck('permissions.name')->all());
        $this->assertEqualsCanonicalizing(self::PERMISSIONS, DB::table('public.permissions')->pluck('name')->all());

        foreach (self::PERMISSIONS as $permission) {
            $this->assertDatabaseHas('permissions', [
                'name' => $permission,
                'group' => 'school',
                ...config('school_rbac.permissions')[$permission],
            ]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $permission));
        }

        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', 'school.unrelated.view'));
        $marker = $this->marker();
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $value = json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(3, $value);
        $this->assertSame(1, $value['catalog_version']);
        $this->assertSame($administrator->id, $value['administrator_user_id']);
        $this->assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z\z/', $value['activated_at']);
    }

    public function test_exact_repeat_uses_no_data_writes(): void
    {
        $this->provisionAdministrator();
        $this->confirmActivation()->assertSuccessful()->run();
        $marker = $this->marker();
        $writes = [];

        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (preg_match('/\A\s*(?:insert|update|delete|truncate|merge)\b/i', $sql)) {
                $writes[] = $sql;
            }
        });

        $this->confirmActivation()
            ->expectsOutput('The initial school administrator is already activated. No permissions were changed.')
            ->assertSuccessful()
            ->run();

        $this->assertSame([], $writes);
        $this->assertSame((array) $marker, (array) $this->marker());
        $this->assertDatabaseCount('permissions', 4);
        $this->assertDatabaseCount('permission_role', 4);
    }

    public function test_neither_partial_nor_complete_revocation_is_automatically_restored(): void
    {
        $administrator = $this->provisionAdministrator();
        $this->confirmActivation()->assertSuccessful()->run();
        $marker = $this->marker();
        $role = Role::query()->sole();
        $permissionId = DB::table('public.permissions')->where('name', self::PERMISSIONS[0])->value('id');

        $role->permissions()->detach($permissionId);
        $this->confirmActivation()->expectsOutput(self::STATE_MISMATCH)->assertExitCode(Command::FAILURE)->run();
        $this->assertDatabaseCount('permission_role', 3);
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::PERMISSIONS[0]));

        $role->permissions()->detach();
        $this->confirmActivation()->expectsOutput(self::STATE_MISMATCH)->assertExitCode(Command::FAILURE)->run();
        $this->assertDatabaseCount('permissions', 4);
        $this->assertDatabaseCount('permission_role', 0);
        $this->assertSame((array) $marker, (array) $this->marker());
    }

    public function test_it_refuses_a_conflicting_activation_marker_without_overwriting_it(): void
    {
        $administrator = $this->provisionAdministrator();
        DB::table('public.school_settings')->insert([
            'key' => self::MARKER,
            'value' => json_encode([
                'catalog_version' => 2,
                'administrator_user_id' => $administrator->id,
                'activated_at' => '2026-01-01T00:00:00.000000Z',
            ], JSON_THROW_ON_ERROR),
            'group' => 'security',
            'type' => 'json',
            'is_system' => true,
            'is_public' => false,
        ]);
        $marker = $this->marker();

        $this->confirmActivation()->expectsOutput(self::STATE_MISMATCH)->assertExitCode(Command::FAILURE)->run();

        $this->assertSame((array) $marker, (array) $this->marker());
        $this->assertDatabaseCount('permissions', 0);
        $this->assertDatabaseCount('permission_role', 0);
    }

    public function test_it_refuses_catalog_and_grants_without_an_activation_marker(): void
    {
        $this->provisionAdministrator();
        $permissionId = DB::table('public.permissions')->insertGetId([
            'name' => 'test.existing',
            'group' => 'test',
            'display_name_ar' => 'صلاحية اختبار',
        ]);
        Role::query()->sole()->permissions()->attach($permissionId);

        $this->confirmActivation()
            ->expectsOutput('A permission catalog or role grants already exist without the activation marker.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertDatabaseCount('permissions', 1);
        $this->assertDatabaseCount('permission_role', 1);
        $this->assertNull($this->marker());
    }

    public function test_it_rejects_catalog_metadata_drift_even_when_grants_exist(): void
    {
        $this->provisionAdministrator();
        $this->confirmActivation()->assertSuccessful()->run();
        DB::table('public.permissions')->where('name', self::PERMISSIONS[0])->update(['group' => 'test']);

        $this->confirmActivation()->expectsOutput(self::STATE_MISMATCH)->assertExitCode(Command::FAILURE)->run();

        $this->assertDatabaseHas('permissions', ['name' => self::PERMISSIONS[0], 'group' => 'test']);
        $this->assertDatabaseCount('permission_role', 4);
    }

    public function test_it_refuses_activation_without_an_initial_administrator(): void
    {
        $this->assertInvalidAdministrator();
    }

    public function test_it_refuses_activation_with_an_unexpected_user(): void
    {
        $this->provisionAdministrator();
        User::factory()->create();

        $this->assertInvalidAdministrator();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_it_refuses_activation_with_an_unexpected_role_assignment(): void
    {
        $administrator = $this->provisionAdministrator();
        $role = Role::query()->forceCreate(['name' => 'test-other-role', 'display_name_ar' => 'دور اختبار']);
        $administrator->roles()->attach($role);

        $this->assertInvalidAdministrator();
        $this->assertDatabaseCount('role_user', 2);
    }

    public function test_it_refuses_a_non_system_administrator_role(): void
    {
        $this->provisionAdministrator();
        DB::table('public.roles')->where('name', 'school_admin')->update(['is_system' => false]);

        $this->assertInvalidAdministrator();
    }

    public function test_it_requires_an_exact_email_confirmation(): void
    {
        $this->provisionAdministrator();
        $this->activationCommand()
            ->expectsQuestion('Confirm the existing administrator email', 'unexpected@example.test')
            ->expectsOutput('The administrator email confirmation does not match.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertNoActivation();
    }

    public function test_it_refuses_when_activation_confirmation_is_declined(): void
    {
        $this->provisionAdministrator();
        $this->activationCommand()
            ->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM, 'no')
            ->expectsOutput('Administrator activation was not confirmed.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertNoActivation();
    }

    public function test_it_rejects_unsafe_targets_without_resolving_a_connection(): void
    {
        DB::shouldReceive('connection')->never();

        $this->activationCommand(['--expected-database' => 'unexpected_database'])->assertExitCode(Command::FAILURE)->run();
        $this->activationCommand(['--connection' => 'sqlite'])->assertExitCode(Command::FAILURE)->run();
        config(['database.connections.pgsql.url' => 'postgresql://127.0.0.1/school_platform_test']);
        $this->activationCommand()->assertExitCode(Command::FAILURE)->run();
        config(['database.connections.pgsql.url' => null, 'database.connections.pgsql.port' => 5433]);
        $this->activationCommand()->assertExitCode(Command::FAILURE)->run();
    }

    public function test_it_rejects_a_mismatched_live_postgresql_identity(): void
    {
        $config = config('database.connections.pgsql');
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->withNoArgs()->once()->andReturn($config);
        $connection->shouldReceive('getConfig')->with('host')->once()->andReturn($config['host']);
        $connection->shouldReceive('selectOne')
            ->once()
            ->withArgs(fn (string $sql, array $bindings, bool $read) => str_contains($sql, 'current_database()') && ! $read)
            ->andReturn((object) ['db' => 'unexpected_database']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->activationCommand()
            ->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)
            ->run();
    }

    public function test_it_rolls_back_the_catalog_and_grants_if_the_marker_write_fails(): void
    {
        $this->provisionAdministrator();
        $countsBeforeFailure = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$countsBeforeFailure): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"')) {
                $countsBeforeFailure = [
                    DB::table('public.permissions')->count(),
                    DB::table('public.permission_role')->count(),
                ];

                throw new RuntimeException('Simulated activation marker write failure.');
            }
        });

        $this->confirmActivation()
            ->expectsOutput('Administrator activation could not be completed.')
            ->doesntExpectOutputToContain('Simulated activation marker write failure.')
            ->assertExitCode(Command::FAILURE)
            ->run();

        $this->assertSame([4, 4], $countsBeforeFailure);
        $this->assertNoActivation();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_it_fails_safely_on_real_postgresql_lock_contention(): void
    {
        $this->provisionAdministrator();
        $name = 'activation_lock_test';
        $config = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($config);
        config(["database.connections.{$name}" => $config]);
        $other = DB::connection($name);

        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $name);
            $session = $other->selectOne('SELECT host(inet_server_addr()) AS host, current_schema() AS schema_name');
            $this->assertSame(DatabaseSafetyGuard::EXPECTED_HOST, $session->host);
            $this->assertSame('public', $session->schema_name);

            $other->beginTransaction();
            // Provisioning already holds locks on the shared tables in the fixture transaction.
            $other->statement('LOCK TABLE public.permissions IN SHARE ROW EXCLUSIVE MODE NOWAIT');

            $this->confirmActivation()
                ->expectsOutput('The activation tables are locked by another session. No permissions were changed.')
                ->assertExitCode(Command::FAILURE)
                ->run();
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertNoActivation();
    }

    public function test_activation_grants_no_implicit_permissions_to_unrelated_roles(): void
    {
        $this->provisionAdministrator();
        $this->confirmActivation()->assertSuccessful()->run();
        $other = User::factory()->create();

        foreach (['teacher', 'student', 'guardian'] as $name) {
            $role = Role::query()->forceCreate(['name' => $name, 'display_name_ar' => 'دور اختبار']);
            $other->roles()->attach($role);
            $this->assertFalse($role->permissions()->exists());
        }

        foreach (self::PERMISSIONS as $permission) {
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $permission));
        }
    }

    private function provisionAdministrator(): User
    {
        $password = 'activation-test-password-42';
        $this->artisan('school:provision-admin', $this->target())
            ->expectsQuestion('Administrator name', 'Activation Test Administrator')
            ->expectsQuestion('Administrator email', self::EMAIL)
            ->expectsConfirmation('Provision the first school administrator in school_platform_test?', 'yes')
            ->expectsQuestion('Administrator password (at least 15 characters and at most 72 bytes)', $password)
            ->expectsQuestion('Confirm administrator password', $password)
            ->assertSuccessful()
            ->run();

        return User::query()->sole();
    }

    private function activationCommand(array $options = []): PendingCommand
    {
        return $this->artisan('school:activate-admin', array_replace($this->target(), $options));
    }

    private function confirmActivation(): PendingCommand
    {
        return $this->activationCommand()
            ->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM, 'yes');
    }

    private function target(): array
    {
        return ['--connection' => 'pgsql', '--expected-database' => DatabaseSafetyGuard::EXPECTED_DATABASE];
    }

    private function marker(): ?object
    {
        return DB::table('public.school_settings')->where('key', self::MARKER)->first();
    }

    private function assertInvalidAdministrator(): void
    {
        $this->activationCommand()->expectsOutput(self::INVALID_ADMINISTRATOR)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoActivation();
    }

    private function assertNoActivation(): void
    {
        $this->assertDatabaseCount('permissions', 0);
        $this->assertDatabaseCount('permission_role', 0);
        $this->assertNull($this->marker());
    }
}
