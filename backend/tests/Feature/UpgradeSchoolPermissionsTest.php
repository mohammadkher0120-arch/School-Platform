<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\PendingCommand;
use Mockery;
use RuntimeException;
use Tests\Support\DatabaseSafetyGuard;
use Tests\TestCase;

class UpgradeSchoolPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    private const EMAIL = 'initial-administrator@example.test';

    private const ACTIVATION = 'security.rbac_activation';

    private const UPGRADE = 'security.rbac_upgrade.v2';

    private const TERMS_UPGRADE = 'security.rbac_upgrade.v3';

    private const STAGES_UPGRADE = 'security.rbac_upgrade.v4';

    private const GRADES_UPGRADE = 'security.rbac_upgrade.v5';

    private const SECTIONS_UPGRADE = 'security.rbac_upgrade.v6';

    private const STUDENTS_UPGRADE = 'security.rbac_upgrade.v7';

    private const ENROLLMENTS_UPGRADE = 'security.rbac_upgrade.v8';

    private const GUARDIANS_UPGRADE = 'security.rbac_upgrade.v9';

    private const TEACHERS_UPGRADE = 'security.rbac_upgrade.v10';

    private const SUBJECTS_UPGRADE = 'security.rbac_upgrade.v11';

    private const CURRICULUM_UPGRADE = 'security.rbac_upgrade.v12';

    private const TEACHER_ASSIGNMENTS_UPGRADE = 'security.rbac_upgrade.v13';

    private const NAMES = ['academic.years.view', 'academic.years.manage'];

    private const TERMS_PERMISSIONS = ['academic.terms.view', 'academic.terms.manage'];

    private const STAGES_PERMISSIONS = ['academic.stages.view', 'academic.stages.manage'];

    private const GRADES_PERMISSIONS = ['academic.grades.view', 'academic.grades.manage'];

    private const SECTIONS_PERMISSIONS = ['academic.sections.view', 'academic.sections.manage'];

    private const STUDENTS_PERMISSIONS = ['academic.students.view', 'academic.students.manage'];

    private const ENROLLMENTS_PERMISSIONS = ['academic.enrollments.view', 'academic.enrollments.manage'];

    private const GUARDIANS_PERMISSIONS = ['academic.guardians.view', 'academic.guardians.manage'];

    private const TEACHERS_PERMISSIONS = ['academic.teachers.view', 'academic.teachers.manage'];

    private const SUBJECTS_PERMISSIONS = ['academic.subjects.view', 'academic.subjects.manage'];

    private const CURRICULUM_PERMISSIONS = ['academic.curriculum.view', 'academic.curriculum.manage'];

    private const TEACHER_ASSIGNMENTS_PERMISSIONS = ['academic.teacher_assignments.view', 'academic.teacher_assignments.manage'];

    private const CONFIRM = 'Apply permission catalog version 2 in school_platform_test?';

    private const CONFIRM_TERMS = 'Apply permission catalog version 3 in school_platform_test?';

    private const CONFIRM_STAGES = 'Apply permission catalog version 4 in school_platform_test?';

    private const CONFIRM_GRADES = 'Apply permission catalog version 5 in school_platform_test?';

    private const CONFIRM_SECTIONS = 'Apply permission catalog version 6 in school_platform_test?';

    private const CONFIRM_STUDENTS = 'Apply permission catalog version 7 in school_platform_test?';

    private const CONFIRM_ENROLLMENTS = 'Apply permission catalog version 8 in school_platform_test?';

    private const CONFIRM_GUARDIANS = 'Apply permission catalog version 9 in school_platform_test?';

    private const CONFIRM_TEACHERS = 'Apply permission catalog version 10 in school_platform_test?';

    private const CONFIRM_SUBJECTS = 'Apply permission catalog version 11 in school_platform_test?';

    private const CONFIRM_CURRICULUM = 'Apply permission catalog version 12 in school_platform_test?';

    private const CONFIRM_TEACHER_ASSIGNMENTS = 'Apply permission catalog version 13 in school_platform_test?';

    public function test_it_adds_the_exact_academic_permissions_to_the_activated_administrator(): void
    {
        $administrator = $this->activatedAdministrator();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $teacher = Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        $other->roles()->attach($teacher);
        $activation = $this->marker(self::ACTIVATION);
        $assignments = DB::table('role_user')->orderBy('user_id')->get()->all();
        $originalDefinitions = DB::table('permissions')->where('group', 'school')->orderBy('id')->get()->all();
        $originalGrants = $role->permissions()->where('group', 'school')->orderBy('permissions.id')->pluck('permissions.id')->all();

        $this->confirmUpgrade()
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('System role school_admin (ID '.$role->id.').')
            ->expectsOutput('Current role member: '.self::EMAIL)
            ->expectsOutput('New permissions: academic.years.view, academic.years.manage')
            ->expectsOutput('Permission catalog version 2 was applied.')
            ->assertSuccessful()->run();

        $this->assertDatabaseCount('permissions', 6);
        $this->assertDatabaseCount('permission_role', 6);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('roles', 2);
        $this->assertEquals($assignments, DB::table('role_user')->orderBy('user_id')->get()->all());
        $this->assertEquals($activation, $this->marker(self::ACTIVATION));
        $this->assertEquals($originalDefinitions, DB::table('permissions')->where('group', 'school')->orderBy('id')->get()->all());
        $this->assertSame($originalGrants, $role->permissions()->where('group', 'school')->orderBy('permissions.id')->pluck('permissions.id')->all());

        $ids = [];
        $definitions = config('school_rbac_upgrades.2.permissions');
        foreach (self::NAMES as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'academic', ...$definitions[$name]]);
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }

        $marker = $this->marker(self::UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $appliedAt = DB::scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL);
        $this->assertEquals([
            'source_version' => 1, 'target_version' => 2, 'role_id' => $role->id, 'role_name' => 'school_admin',
            'permissions' => $ids, 'applied_at' => $appliedAt,
        ], json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_repeated_upgrade_is_a_no_op_and_the_marker_stays_hidden_from_settings(): void
    {
        $administrator = $this->activatedAdministrator();
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'Unchanged school']);
        DB::table('school_settings')->insert(['key' => 'academic.terms_count', 'value' => '3', 'type' => 'integer', 'group' => 'academic']);
        $profile = DB::table('school_profile')->first();
        $setting = $this->marker('academic.terms_count');

        $this->confirmUpgrade()->assertSuccessful()->run();
        $marker = $this->marker(self::UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand()->expectsOutput('Permission catalog version 2 is already applied.')->assertSuccessful()->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::UPGRADE));
        $this->assertEquals($profile, DB::table('school_profile')->first());
        $this->assertEquals($setting, $this->marker('academic.terms_count'));
        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => 3]]);
        $this->putJson('/api/school/settings', ['data' => [self::UPGRADE => 'changed']])->assertUnprocessable();
        $this->assertEquals($marker, $this->marker(self::UPGRADE));
    }

    public function test_it_rejects_missing_or_unsupported_versions_without_resolving_a_connection(): void
    {
        DB::shouldReceive('connection')->never();

        foreach ([null, '1', '26', '04', '05', '06', '07', '08', '09', '010', '011', '012', '013', '014', '015', '016', '017'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput('Supply a supported target version with --to=2, --to=3, --to=4, --to=5, --to=6, --to=7, --to=8, --to=9, --to=10, --to=11, --to=12, --to=13, --to=14, --to=15, --to=16, --to=17, --to=18, --to=19, --to=20, --to=21, --to=22, --to=23, --to=24, or --to=25.')
                ->assertExitCode(Command::FAILURE)->run();
        }
    }

    public function test_it_rejects_non_interactive_invocation_before_connecting(): void
    {
        DB::shouldReceive('connection')->never();

        $this->upgradeCommand(['--no-interaction' => true])->expectsOutput('The permission upgrade requires interactive confirmation.')
            ->assertExitCode(Command::FAILURE)->run();
    }

    public function test_it_rejects_unsafe_connection_options_without_resolving_a_connection(): void
    {
        DB::shouldReceive('connection')->never();

        $this->upgradeCommand(['--connection' => 'sqlite'])->assertExitCode(Command::FAILURE)->run();
        $this->upgradeCommand(['--expected-database' => 'unapproved_target'])->assertExitCode(Command::FAILURE)->run();
        config(['database.connections.pgsql.url' => 'postgresql://127.0.0.1/school_platform_test']);
        $this->upgradeCommand()->assertExitCode(Command::FAILURE)->run();
        config(['database.connections.pgsql.url' => null, 'database.connections.pgsql.port' => 5433]);
        $this->upgradeCommand()->assertExitCode(Command::FAILURE)->run();
    }

    public function test_it_rejects_a_mismatched_live_database_identity(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->once()->andReturn(config('database.connections.pgsql'));
        $connection->shouldReceive('selectOne')->once()
            ->withArgs(fn (string $sql, array $bindings, bool $read): bool => str_contains($sql, 'current_database()') && ! $read)
            ->andReturn((object) ['db' => 'unapproved_target']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->upgradeCommand()->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)->run();
    }

    public function test_it_rejects_missing_and_invalid_version_1_activation_records(): void
    {
        $message = 'The version 1 activation record is missing or invalid.';
        $this->upgradeCommand()->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoUpgrade();

        $this->activatedAdministrator();
        DB::table('school_settings')->where('key', self::ACTIVATION)->update(['value' => '{"catalog_version":1}']);
        $this->upgradeCommand()->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoUpgrade();
    }

    public function test_it_rejects_drift_in_a_version_1_permission_definition(): void
    {
        $this->activatedAdministrator();
        DB::table('permissions')->where('name', 'school.profile.view')->update(['display_name_en' => 'Conflicting label']);

        $this->upgradeCommand()->expectsOutput('The version 1 permission definitions do not match the activation catalog.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoUpgrade();
    }

    public function test_it_rejects_an_unexpected_administrator_or_additional_system_role_member(): void
    {
        $administrator = $this->activatedAdministrator();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $other->roles()->attach($role);
        $message = 'Expected the version 1 administrator to be the sole member of the system school_admin role.';

        $this->upgradeCommand()->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoUpgrade();

        $administrator->roles()->detach($role);
        $this->upgradeCommand()->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoUpgrade();
    }

    public function test_it_rejects_even_an_exact_version_2_definition_without_the_upgrade_record(): void
    {
        $this->activatedAdministrator();
        $name = self::NAMES[0];
        Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.2.permissions')[$name]]);

        $this->upgradeCommand()->expectsOutput('The existing version 2 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertSame([$name], $this->version2Names());
        $this->assertDatabaseCount('permission_role', 4);
        $this->assertNull($this->marker(self::UPGRADE));
    }

    public function test_it_rejects_conflicting_version_2_metadata_without_repairing_it(): void
    {
        $this->activatedAdministrator();
        $this->confirmUpgrade()->assertSuccessful()->run();
        $marker = $this->marker(self::UPGRADE);
        DB::table('permissions')->where('name', self::NAMES[0])->update(['group' => 'incorrect']);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand()->expectsOutput('The existing version 2 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::UPGRADE));
        $this->assertDatabaseHas('permissions', ['name' => self::NAMES[0], 'group' => 'incorrect']);
    }

    public function test_it_refuses_a_marker_with_changed_flags_and_the_settings_api_still_hides_it(): void
    {
        $administrator = $this->activatedAdministrator();
        $this->confirmUpgrade()->assertSuccessful()->run();
        DB::table('school_settings')->where('key', self::UPGRADE)->update(['is_public' => true, 'is_system' => false]);
        $marker = $this->marker(self::UPGRADE);

        $this->upgradeCommand()->expectsOutput('The existing version 2 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertEquals($marker, $this->marker(self::UPGRADE));
        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
    }

    public function test_it_preserves_a_version_1_revocation_during_the_upgrade(): void
    {
        $administrator = $this->activatedAdministrator();
        $role = $administrator->roles()->sole();
        $permission = Permission::query()->where('name', 'school.profile.view')->sole();
        $role->permissions()->detach($permission);
        $activation = $this->marker(self::ACTIVATION);

        $this->confirmUpgrade()->expectsOutput('Version 1 grants present: 3/4.')->assertSuccessful()->run();

        $this->assertDatabaseMissing('permission_role', ['role_id' => $role->id, 'permission_id' => $permission->id]);
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $permission->name));
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::NAMES[0]));
        $this->assertDatabaseCount('permission_role', 5);
        $this->assertEquals($activation, $this->marker(self::ACTIVATION));
    }

    public function test_it_reports_a_version_2_revocation_without_restoring_the_grant(): void
    {
        $administrator = $this->activatedAdministrator();
        $this->confirmUpgrade()->assertSuccessful()->run();
        $administrator->roles()->sole()->permissions()->detach(Permission::query()->where('name', self::NAMES[0])->sole());
        $marker = $this->marker(self::UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand()
            ->expectsOutput('Permission catalog version 2 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::UPGRADE));
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::NAMES[0]));
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::NAMES[1]));
    }

    public function test_it_requires_the_exact_administrator_email_and_explicit_confirmation(): void
    {
        $this->activatedAdministrator();

        $this->upgradeCommand()->expectsQuestion('Confirm the existing administrator email', 'wrong@example.test')
            ->expectsOutput('The administrator email confirmation does not match.')->assertExitCode(Command::FAILURE)->run();
        $this->upgradeCommand()->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM, 'no')->expectsOutput('The permission upgrade was not confirmed.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertNoUpgrade();
    }

    public function test_it_rolls_back_both_definitions_and_grants_if_the_marker_write_fails(): void
    {
        $this->activatedAdministrator();
        $activation = $this->marker(self::ACTIVATION);
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"')) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                throw new RuntimeException('Injected upgrade marker failure.');
            }
        });

        $this->confirmUpgrade()->expectsOutput('The permission upgrade could not be completed.')
            ->doesntExpectOutputToContain('Injected upgrade marker failure.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([6, 6], $observedCounts);
        $this->assertDatabaseCount('permissions', 4);
        $this->assertDatabaseCount('permission_role', 4);
        $this->assertEquals($activation, $this->marker(self::ACTIVATION));
        $this->assertNoUpgrade();
    }

    public function test_it_refuses_real_postgresql_lock_contention_without_writes(): void
    {
        $this->activatedAdministrator();
        $name = 'permission_upgrade_lock_test';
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
            $other->statement('LOCK TABLE public.permissions IN ROW EXCLUSIVE MODE NOWAIT');

            $this->confirmUpgrade()->expectsOutput('The permission upgrade tables are locked by another session.')
                ->assertExitCode(Command::FAILURE)->run();
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertDatabaseCount('permissions', 4);
        $this->assertDatabaseCount('permission_role', 4);
        $this->assertNoUpgrade();
    }

    public function test_version_3_adds_only_term_permissions_to_the_activated_administrator(): void
    {
        $administrator = $this->upgradedToVersion2();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $teacher = Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        $other->roles()->attach($teacher);
        $activation = $this->marker(self::ACTIVATION);
        $yearsUpgrade = $this->marker(self::UPGRADE);
        $oldPermissions = DB::table('permissions')->orderBy('id')->get()->all();
        $oldGrants = DB::table('permission_role')->orderBy('permission_id')->get()->all();
        $memberships = DB::table('role_user')->orderBy('user_id')->get()->all();

        $this->confirmUpgrade(3)
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('System role school_admin (ID '.$role->id.').')
            ->expectsOutput('Current role member: '.self::EMAIL)
            ->expectsOutput('New permissions: academic.terms.view, academic.terms.manage')
            ->expectsOutput('Permission catalog version 3 was applied.')
            ->assertSuccessful()->run();

        $this->assertDatabaseCount('permissions', 8);
        $this->assertDatabaseCount('permission_role', 8);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('roles', 2);
        $this->assertEquals($oldPermissions, DB::table('permissions')->whereNotIn('name', self::TERMS_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($oldGrants, DB::table('permission_role')->whereIn('permission_id', array_column($oldPermissions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertEquals($memberships, DB::table('role_user')->orderBy('user_id')->get()->all());
        $this->assertEquals($activation, $this->marker(self::ACTIVATION));
        $this->assertEquals($yearsUpgrade, $this->marker(self::UPGRADE));

        $definitions = config('school_rbac_upgrades.3.permissions');
        $ids = [];
        foreach (self::TERMS_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'academic', ...$definitions[$name]]);
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }

        $marker = $this->marker(self::TERMS_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $appliedAt = DB::scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL);
        $this->assertEquals([
            'source_version' => 2, 'target_version' => 3, 'role_id' => $role->id, 'role_name' => 'school_admin',
            'permissions' => $ids, 'applied_at' => $appliedAt,
        ], json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR));

        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
        $this->putJson('/api/school/settings', ['data' => [self::TERMS_UPGRADE => 'changed']])->assertUnprocessable();
        $this->assertEquals($marker, $this->marker(self::TERMS_UPGRADE));
    }

    public function test_version_3_requires_a_recorded_version_2_upgrade(): void
    {
        $this->activatedAdministrator();
        $this->upgradeCommand(['--to' => '3'])->expectsOutput('Permission catalog version 2 must be applied before version 3.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoTermsUpgrade();

        $this->confirmUpgrade()->assertSuccessful()->run();
        DB::table('school_settings')->where('key', self::UPGRADE)->delete();
        $this->upgradeCommand(['--to' => '3'])->expectsOutput('The existing version 2 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertDatabaseCount('permissions', 6);
        $this->assertDatabaseCount('permission_role', 6);
        $this->assertNoTermsUpgrade();
    }

    public function test_version_3_rejects_corrupted_version_2_definitions_and_unexpected_grantees(): void
    {
        $this->upgradedToVersion2();
        $marker = $this->marker(self::UPGRADE);
        $permission = Permission::query()->where('name', self::NAMES[0])->sole();
        DB::table('permissions')->where('id', $permission->id)->update(['group' => 'incorrect']);

        $this->upgradeCommand(['--to' => '3'])->expectsOutput('The existing version 2 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoTermsUpgrade();

        DB::table('permissions')->where('id', $permission->id)->update(['group' => 'academic']);
        $teacher = Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        $teacher->permissions()->attach($permission);
        $this->upgradeCommand(['--to' => '3'])->expectsOutput('Version 2 permissions have unexpected role assignments.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoTermsUpgrade();
        $this->assertEquals($marker, $this->marker(self::UPGRADE));
        $this->assertDatabaseHas('permission_role', ['role_id' => $teacher->id, 'permission_id' => $permission->id]);
    }

    public function test_version_3_rejects_unexpected_system_role_membership(): void
    {
        $administrator = $this->upgradedToVersion2();
        User::factory()->create()->roles()->attach($administrator->roles()->sole());

        $this->upgradeCommand(['--to' => '3'])->expectsOutput('Expected the version 1 administrator to be the sole member of the system school_admin role.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertNoTermsUpgrade();
    }

    public function test_version_3_repeat_is_a_no_op_and_the_older_command_refuses_to_reapply(): void
    {
        $this->upgradedToVersion2();
        $this->confirmUpgrade(3)->assertSuccessful()->run();
        $marker = $this->marker(self::TERMS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '3'])->expectsOutput('Permission catalog version 3 is already applied.')
            ->assertSuccessful()->run();
        $this->upgradeCommand()->expectsOutput('Version 3 permission state exists. Use --to=3 to inspect the newer upgrade.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::TERMS_UPGRADE));
        $this->assertDatabaseCount('permission_role', 8);
    }

    public function test_older_upgrade_refuses_even_if_version_2_artifacts_have_been_removed(): void
    {
        $this->upgradedToVersion2();
        $this->confirmUpgrade(3)->assertSuccessful()->run();
        DB::table('school_settings')->where('key', self::UPGRADE)->delete();
        DB::table('permissions')->whereIn('name', self::NAMES)->delete();
        $marker = $this->marker(self::TERMS_UPGRADE);

        $this->upgradeCommand()->expectsOutput('Version 3 permission state exists. Use --to=3 to inspect the newer upgrade.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertNoUpgrade();
        $this->assertEquals($marker, $this->marker(self::TERMS_UPGRADE));
        $this->assertDatabaseCount('permission_role', 6);
    }

    public function test_version_3_preserves_revoked_version_1_and_version_2_grants(): void
    {
        $administrator = $this->upgradedToVersion2();
        $role = $administrator->roles()->sole();
        $revoked = ['school.profile.view', ...self::NAMES];
        $role->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = [$this->marker(self::ACTIVATION), $this->marker(self::UPGRADE)];

        $this->confirmUpgrade(3)->expectsOutput('Version 1 grants present: 3/4.')
            ->expectsOutput('Version 2 grants present: 0/2.')->assertSuccessful()->run();

        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::TERMS_PERMISSIONS[0]));
        $this->assertDatabaseCount('permission_role', 5);
        $this->assertEquals($history, [$this->marker(self::ACTIVATION), $this->marker(self::UPGRADE)]);
    }

    public function test_version_3_reports_revoked_grants_without_restoring_them(): void
    {
        $administrator = $this->upgradedToVersion2();
        $this->confirmUpgrade(3)->assertSuccessful()->run();
        $administrator->roles()->sole()->permissions()->detach(Permission::query()->where('name', self::TERMS_PERMISSIONS[0])->sole());
        $marker = $this->marker(self::TERMS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '3'])
            ->expectsOutput('Permission catalog version 3 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::TERMS_UPGRADE));
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::TERMS_PERMISSIONS[0]));
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::TERMS_PERMISSIONS[1]));
    }

    public function test_version_3_refuses_unrecorded_definitions_without_adopting_them(): void
    {
        $this->upgradedToVersion2();
        $name = self::TERMS_PERMISSIONS[0];
        Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.3.permissions')[$name]]);

        $this->upgradeCommand(['--to' => '3'])->expectsOutput('The existing version 3 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertDatabaseCount('permissions', 7);
        $this->assertDatabaseCount('permission_role', 6);
        $this->assertNull($this->marker(self::TERMS_UPGRADE));
        $this->assertDatabaseMissing('permissions', ['name' => self::TERMS_PERMISSIONS[1]]);
    }

    public function test_version_3_refuses_corrupted_marker_flags_and_settings_still_hides_it(): void
    {
        $administrator = $this->upgradedToVersion2();
        $this->confirmUpgrade(3)->assertSuccessful()->run();
        DB::table('school_settings')->where('key', self::TERMS_UPGRADE)->update(['is_public' => true, 'is_system' => false]);
        $marker = $this->marker(self::TERMS_UPGRADE);

        $this->upgradeCommand(['--to' => '3'])->expectsOutput('The existing version 3 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertEquals($marker, $this->marker(self::TERMS_UPGRADE));
        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
    }

    public function test_version_3_rejects_a_mismatched_live_database_identity(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->once()->andReturn(config('database.connections.pgsql'));
        $connection->shouldReceive('selectOne')->once()
            ->withArgs(fn (string $sql, array $bindings, bool $read): bool => str_contains($sql, 'current_database()') && ! $read)
            ->andReturn((object) ['db' => 'unapproved_target']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->upgradeCommand(['--to' => '3'])->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)->run();
    }

    public function test_version_3_declined_confirmation_leaves_the_state_unchanged(): void
    {
        $this->upgradedToVersion2();
        $this->upgradeCommand(['--to' => '3'])->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM_TERMS, 'no')->expectsOutput('The permission upgrade was not confirmed.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertNoTermsUpgrade();
        $this->assertDatabaseCount('permission_role', 6);
    }

    public function test_version_3_rolls_back_both_definitions_and_grants_when_its_marker_write_fails(): void
    {
        $this->upgradedToVersion2();
        $history = [$this->marker(self::ACTIVATION), $this->marker(self::UPGRADE)];
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"') && in_array(self::TERMS_UPGRADE, $bindings, true)) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                DB::select('SELECT 1 / 0');
            }
        });

        $this->confirmUpgrade(3)->expectsOutput('The permission upgrade failed during a database operation.')
            ->doesntExpectOutputToContain('division by zero')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([8, 8], $observedCounts);
        $this->assertDatabaseCount('permissions', 6);
        $this->assertDatabaseCount('permission_role', 6);
        $this->assertNoTermsUpgrade();
        $this->assertEquals($history, [$this->marker(self::ACTIVATION), $this->marker(self::UPGRADE)]);
    }

    public function test_version_3_rejects_real_postgresql_lock_contention_without_writes(): void
    {
        $this->recordUpgradeFixture($this->activatedAdministrator()->roles()->sole(), 2);
        $this->assertUpgradeBlockedByConcurrentLock(3);

        $this->assertDatabaseCount('permissions', 6);
        $this->assertDatabaseCount('permission_role', 6);
        $this->assertNoTermsUpgrade();
    }

    public function test_version_4_adds_only_stage_permissions_after_versions_1_through_3(): void
    {
        $administrator = $this->upgradedToVersion3();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $teacher = Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        $other->roles()->attach($teacher);
        $history = $this->version3History();
        $previousPermissions = DB::table('permissions')->orderBy('id')->get()->all();
        $previousGrants = DB::table('permission_role')->orderBy('permission_id')->get()->all();
        $memberships = DB::table('role_user')->orderBy('user_id')->get()->all();

        $this->confirmUpgrade(4)
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('System role school_admin (ID '.$role->id.').')
            ->expectsOutput('Current role member: '.self::EMAIL)
            ->expectsOutput('New permissions: academic.stages.view, academic.stages.manage')
            ->expectsOutput('Permission catalog version 4 was applied.')
            ->assertSuccessful()->run();

        $this->assertDatabaseCount('permissions', 10);
        $this->assertDatabaseCount('permission_role', 10);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('roles', 2);
        $this->assertEquals($memberships, DB::table('role_user')->orderBy('user_id')->get()->all());
        $this->assertEquals($previousPermissions, DB::table('permissions')->whereNotIn('name', self::STAGES_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($previousGrants, DB::table('permission_role')->whereIn('permission_id', array_column($previousPermissions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertEquals($history, $this->version3History());

        $definitions = config('school_rbac_upgrades.4.permissions');
        $ids = [];
        foreach (self::STAGES_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'academic', ...$definitions[$name]]);
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }

        $marker = $this->marker(self::STAGES_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $appliedAt = DB::scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL);
        $this->assertEquals([
            'source_version' => 3, 'target_version' => 4, 'role_id' => $role->id, 'role_name' => 'school_admin',
            'permissions' => $ids, 'applied_at' => $appliedAt,
        ], json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_version_4_requires_valid_version_3_history(): void
    {
        $this->upgradedToVersion2();
        $this->upgradeCommand(['--to' => '4'])->expectsOutput('Permission catalog version 3 must be applied before version 4.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoStagesUpgrade();

        $this->confirmUpgrade(3)->assertSuccessful()->run();
        $record = json_decode($this->marker(self::TERMS_UPGRADE)->value, true, flags: JSON_THROW_ON_ERROR);
        $record['source_version'] = 1;
        DB::table('school_settings')->where('key', self::TERMS_UPGRADE)->update(['value' => json_encode($record, JSON_THROW_ON_ERROR)]);
        $history = $this->version3History();
        $this->upgradeCommand(['--to' => '4'])->expectsOutput('The existing version 3 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertEquals($history, $this->version3History());
        $this->assertDatabaseCount('permissions', 8);
        $this->assertDatabaseCount('permission_role', 8);
        $this->assertNoStagesUpgrade();
    }

    public function test_version_4_refuses_unexpected_version_3_role_assignments(): void
    {
        $this->upgradedToVersion3();
        $teacher = Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        $permission = Permission::query()->where('name', self::TERMS_PERMISSIONS[0])->sole();
        $teacher->permissions()->attach($permission);

        $this->upgradeCommand(['--to' => '4'])->expectsOutput('Version 3 permissions have unexpected role assignments.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $teacher->id]);
        $this->assertDatabaseCount('permission_role', 9);
        $this->assertNoStagesUpgrade();
    }

    public function test_version_4_rejects_unexpected_system_role_membership(): void
    {
        $administrator = $this->upgradedToVersion3();
        User::factory()->create()->roles()->attach($administrator->roles()->sole());

        $this->upgradeCommand(['--to' => '4'])->expectsOutput('Expected the version 1 administrator to be the sole member of the system school_admin role.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertNoStagesUpgrade();
        $this->assertDatabaseCount('permission_role', 8);
    }

    public function test_version_4_repeat_is_a_no_op(): void
    {
        $this->upgradedToVersion3();
        $this->confirmUpgrade(4)->assertSuccessful()->run();
        $history = $this->version3History();
        $marker = $this->marker(self::STAGES_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '4'])->expectsOutput('Permission catalog version 4 is already applied.')
            ->assertSuccessful()->run();

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version3History());
        $this->assertEquals($marker, $this->marker(self::STAGES_UPGRADE));
        $this->assertDatabaseCount('permission_role', 10);
    }

    public function test_version_4_preserves_revoked_grants_from_versions_1_through_3(): void
    {
        $administrator = $this->upgradedToVersion3();
        $role = $administrator->roles()->sole();
        $revoked = ['school.profile.view', self::NAMES[0], self::TERMS_PERMISSIONS[0]];
        $role->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = $this->version3History();

        $this->confirmUpgrade(4)->expectsOutput('Version 1 grants present: 3/4.')
            ->expectsOutput('Version 2 grants present: 1/2.')->expectsOutput('Version 3 grants present: 1/2.')
            ->assertSuccessful()->run();

        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
        foreach (self::STAGES_PERMISSIONS as $name) {
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
        }
        $this->assertDatabaseCount('permissions', 10);
        $this->assertDatabaseCount('permission_role', 7);
        $this->assertEquals($history, $this->version3History());
    }

    public function test_version_4_reports_a_revocation_without_restoring_the_grant(): void
    {
        $administrator = $this->upgradedToVersion3();
        $this->confirmUpgrade(4)->assertSuccessful()->run();
        $permission = Permission::query()->where('name', self::STAGES_PERMISSIONS[0])->sole();
        $administrator->roles()->sole()->permissions()->detach($permission);
        $marker = $this->marker(self::STAGES_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '4'])
            ->expectsOutput('Permission catalog version 4 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::STAGES_UPGRADE));
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::STAGES_PERMISSIONS[0]));
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::STAGES_PERMISSIONS[1]));
    }

    public function test_version_4_refuses_partial_state_with_an_unrecorded_permission_and_grant(): void
    {
        $role = $this->upgradedToVersion3()->roles()->sole();
        $name = self::STAGES_PERMISSIONS[0];
        $permission = Permission::query()->forceCreate([
            'name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.4.permissions')[$name],
        ]);
        $role->permissions()->attach($permission);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '4'])->expectsOutput('The existing version 4 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertDatabaseCount('permissions', 9);
        $this->assertDatabaseCount('permission_role', 9);
        $this->assertDatabaseHas('permission_role', ['role_id' => $role->id, 'permission_id' => $permission->id]);
        $this->assertDatabaseMissing('permissions', ['name' => self::STAGES_PERMISSIONS[1]]);
        $this->assertNull($this->marker(self::STAGES_UPGRADE));
    }

    public function test_version_4_refuses_conflicting_recorded_permission_definitions(): void
    {
        $this->upgradedToVersion3();
        $this->confirmUpgrade(4)->assertSuccessful()->run();
        $marker = $this->marker(self::STAGES_UPGRADE);
        DB::table('permissions')->where('name', self::STAGES_PERMISSIONS[0])->update(['group' => 'incorrect']);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '4'])->expectsOutput('The existing version 4 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::STAGES_UPGRADE));
        $this->assertDatabaseHas('permissions', ['name' => self::STAGES_PERMISSIONS[0], 'group' => 'incorrect']);
        $this->assertDatabaseCount('permission_role', 10);
    }

    public function test_version_4_rejects_a_mismatched_live_database_identity(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->once()->andReturn(config('database.connections.pgsql'));
        $connection->shouldReceive('selectOne')->once()
            ->withArgs(fn (string $sql, array $bindings, bool $read): bool => str_contains($sql, 'current_database()') && ! $read)
            ->andReturn((object) ['db' => 'unapproved_target']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->upgradeCommand(['--to' => '4'])->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)->run();
    }

    public function test_version_4_declined_confirmation_leaves_the_state_unchanged(): void
    {
        $this->upgradedToVersion3();
        $history = $this->version3History();
        $this->upgradeCommand(['--to' => '4'])->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM_STAGES, 'no')->expectsOutput('The permission upgrade was not confirmed.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertNoStagesUpgrade();
        $this->assertDatabaseCount('permission_role', 8);
        $this->assertEquals($history, $this->version3History());
    }

    public function test_version_4_rolls_back_both_definitions_and_grants_when_its_marker_write_fails(): void
    {
        $this->upgradedToVersion3();
        $history = $this->version3History();
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"') && in_array(self::STAGES_UPGRADE, $bindings, true)) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                DB::select('SELECT 1 / 0');
            }
        });

        $this->confirmUpgrade(4)->expectsOutput('The permission upgrade failed during a database operation.')
            ->doesntExpectOutputToContain('division by zero')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([10, 10], $observedCounts);
        $this->assertDatabaseCount('permissions', 8);
        $this->assertDatabaseCount('permission_role', 8);
        $this->assertNoStagesUpgrade();
        $this->assertEquals($history, $this->version3History());
    }

    public function test_version_4_rejects_real_postgresql_lock_contention_without_writes(): void
    {
        $role = $this->activatedAdministrator()->roles()->sole();
        $this->recordUpgradeFixture($role, 2);
        $this->recordUpgradeFixture($role, 3);
        $history = $this->version3History();
        $this->assertUpgradeBlockedByConcurrentLock(4);

        $this->assertDatabaseCount('permissions', 8);
        $this->assertDatabaseCount('permission_role', 8);
        $this->assertNoStagesUpgrade();
        $this->assertEquals($history, $this->version3History());
    }

    public function test_version_4_marker_is_hidden_and_cannot_be_written_through_school_settings(): void
    {
        $administrator = $this->upgradedToVersion3();
        $this->confirmUpgrade(4)->assertSuccessful()->run();
        // The settings allowlist must protect the marker even when its flags are corrupted.
        DB::table('school_settings')->where('key', self::STAGES_UPGRADE)->update(['is_public' => true, 'is_system' => false]);
        $marker = $this->marker(self::STAGES_UPGRADE);

        $this->upgradeCommand(['--to' => '4'])->expectsOutput('The existing version 4 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
        $this->putJson('/api/school/settings', ['data' => [self::STAGES_UPGRADE => 'changed']])->assertUnprocessable();

        $this->assertEquals($marker, $this->marker(self::STAGES_UPGRADE));
    }

    public function test_older_upgrades_refuse_when_complete_or_partial_version_4_state_exists(): void
    {
        $administrator = $this->upgradedToVersion3();
        $this->confirmUpgrade(4)->assertSuccessful()->run();
        $role = $administrator->roles()->sole();
        $revoked = [self::NAMES[0], self::TERMS_PERMISSIONS[0]];
        $role->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = $this->version3History();
        $marker = $this->marker(self::STAGES_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);
        $message = 'Version 4 permission state exists. Use --to=4 to inspect the newer upgrade.';

        foreach (['2', '3'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::STAGES_UPGRADE));

        DB::table('school_settings')->where('key', self::STAGES_UPGRADE)->delete();
        DB::table('permissions')->where('name', self::STAGES_PERMISSIONS[1])->delete();
        $writes = [];
        foreach (['2', '3'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version3History());
        $this->assertNull($this->marker(self::STAGES_UPGRADE));
        $this->assertDatabaseCount('permission_role', 7);
        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
    }

    public function test_version_5_adds_only_grade_permissions_after_versions_1_through_4(): void
    {
        $administrator = $this->upgradedToVersion4();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $teacher = Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        $other->roles()->attach($teacher);
        DB::table('school_settings')->insert(['key' => 'academic.terms_count', 'value' => '2', 'type' => 'integer', 'group' => 'academic']);
        DB::table('educational_stages')->insert(['code' => 'primary', 'name_ar' => 'الابتدائية', 'display_order' => 1]);
        $tables = ['users', 'roles', 'role_user', 'school_settings', 'educational_stages'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->get()->all();
        }
        $previousPermissions = DB::table('permissions')->orderBy('id')->get()->all();
        $previousGrants = DB::table('permission_role')->orderBy('permission_id')->get()->all();

        $this->confirmUpgrade(5)
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('System role school_admin (ID '.$role->id.').')
            ->expectsOutput('Current role member: '.self::EMAIL)
            ->expectsOutput('New permissions: academic.grades.view, academic.grades.manage')
            ->expectsOutput('Permission catalog version 5 was applied.')
            ->assertSuccessful()->run();

        $this->assertDatabaseCount('permissions', 12);
        $this->assertDatabaseCount('permission_role', 12);
        foreach ($tables as $table) {
            $query = DB::table($table);
            if ($table === 'school_settings') {
                $query->where('key', '<>', self::GRADES_UPGRADE);
            }
            $this->assertEqualsCanonicalizing($before[$table], $query->get()->all());
        }
        $this->assertEquals($previousPermissions, DB::table('permissions')->whereNotIn('name', self::GRADES_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($previousGrants, DB::table('permission_role')->whereIn('permission_id', array_column($previousPermissions, 'id'))->orderBy('permission_id')->get()->all());

        $definitions = config('school_rbac_upgrades.5.permissions');
        $ids = [];
        foreach (self::GRADES_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'academic', ...$definitions[$name]]);
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }

        $marker = $this->marker(self::GRADES_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $appliedAt = DB::scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL);
        $this->assertEquals([
            'source_version' => 4, 'target_version' => 5, 'role_id' => $role->id, 'role_name' => 'school_admin',
            'permissions' => $ids, 'applied_at' => $appliedAt,
        ], json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_version_5_requires_valid_version_4_history(): void
    {
        $this->upgradedToVersion3();
        $this->upgradeCommand(['--to' => '5'])->expectsOutput('Permission catalog version 4 must be applied before version 5.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoGradesUpgrade();

        $this->confirmUpgrade(4)->assertSuccessful()->run();
        $record = json_decode($this->marker(self::STAGES_UPGRADE)->value, true, flags: JSON_THROW_ON_ERROR);
        $record['source_version'] = 2;
        DB::table('school_settings')->where('key', self::STAGES_UPGRADE)->update(['value' => json_encode($record, JSON_THROW_ON_ERROR)]);
        $history = $this->version4History();

        $this->upgradeCommand(['--to' => '5'])->expectsOutput('The existing version 4 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertEquals($history, $this->version4History());
        $this->assertDatabaseCount('permissions', 10);
        $this->assertDatabaseCount('permission_role', 10);
        $this->assertNoGradesUpgrade();
    }

    public function test_version_5_rejects_a_replacement_or_an_additional_system_role_member(): void
    {
        $administrator = $this->upgradedToVersion4();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $other->roles()->attach($role);
        $message = 'Expected the version 1 administrator to be the sole member of the system school_admin role.';

        $this->upgradeCommand(['--to' => '5'])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoGradesUpgrade();

        $administrator->roles()->detach($role);
        $this->upgradeCommand(['--to' => '5'])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();

        $this->assertDatabaseHas('role_user', ['role_id' => $role->id, 'user_id' => $other->id]);
        $this->assertDatabaseCount('role_user', 1);
        $this->assertDatabaseCount('permission_role', 10);
        $this->assertNoGradesUpgrade();
    }

    public function test_version_5_repeat_is_a_no_op(): void
    {
        $this->upgradedToVersion4();
        $this->confirmUpgrade(5)->assertSuccessful()->run();
        $history = $this->version4History();
        $marker = $this->marker(self::GRADES_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '5'])->expectsOutput('Permission catalog version 5 is already applied.')
            ->assertSuccessful()->run();

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version4History());
        $this->assertEquals($marker, $this->marker(self::GRADES_UPGRADE));
        $this->assertDatabaseCount('permission_role', 12);
    }

    public function test_version_5_preserves_revoked_grants_from_versions_1_through_4(): void
    {
        $administrator = $this->upgradedToVersion4();
        $role = $administrator->roles()->sole();
        $revoked = ['school.profile.view', self::NAMES[0], self::TERMS_PERMISSIONS[0], self::STAGES_PERMISSIONS[0]];
        $role->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = $this->version4History();

        $this->confirmUpgrade(5)->expectsOutput('Version 1 grants present: 3/4.')
            ->expectsOutput('Version 2 grants present: 1/2.')->expectsOutput('Version 3 grants present: 1/2.')
            ->expectsOutput('Version 4 grants present: 1/2.')->assertSuccessful()->run();

        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
        foreach (self::GRADES_PERMISSIONS as $name) {
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
        }
        $this->assertDatabaseCount('permissions', 12);
        $this->assertDatabaseCount('permission_role', 8);
        $this->assertEquals($history, $this->version4History());
    }

    public function test_version_5_reports_a_revocation_without_restoring_the_grant(): void
    {
        $administrator = $this->upgradedToVersion4();
        $this->confirmUpgrade(5)->assertSuccessful()->run();
        $permission = Permission::query()->where('name', self::GRADES_PERMISSIONS[0])->sole();
        $administrator->roles()->sole()->permissions()->detach($permission);
        $marker = $this->marker(self::GRADES_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '5'])
            ->expectsOutput('Permission catalog version 5 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::GRADES_UPGRADE));
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::GRADES_PERMISSIONS[0]));
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::GRADES_PERMISSIONS[1]));
    }

    public function test_version_5_refuses_a_partial_unrecorded_permission_and_grant(): void
    {
        $role = $this->upgradedToVersion4()->roles()->sole();
        $name = self::GRADES_PERMISSIONS[0];
        $permission = Permission::query()->forceCreate([
            'name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.5.permissions')[$name],
        ]);
        $role->permissions()->attach($permission);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '5'])->expectsOutput('The existing version 5 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertDatabaseCount('permissions', 11);
        $this->assertDatabaseCount('permission_role', 11);
        $this->assertDatabaseHas('permission_role', ['role_id' => $role->id, 'permission_id' => $permission->id]);
        $this->assertDatabaseMissing('permissions', ['name' => self::GRADES_PERMISSIONS[1]]);
        $this->assertNull($this->marker(self::GRADES_UPGRADE));
    }

    public function test_older_upgrades_refuse_when_complete_or_partial_version_5_state_exists(): void
    {
        $administrator = $this->upgradedToVersion4();
        $this->confirmUpgrade(5)->assertSuccessful()->run();
        $revoked = [self::NAMES[0], self::TERMS_PERMISSIONS[0], self::STAGES_PERMISSIONS[0]];
        $administrator->roles()->sole()->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = $this->version4History();
        $marker = $this->marker(self::GRADES_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);
        $message = 'Version 5 permission state exists. Use --to=5 to inspect the newer upgrade.';

        foreach (['2', '3', '4'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::GRADES_UPGRADE));

        DB::table('school_settings')->where('key', self::GRADES_UPGRADE)->delete();
        DB::table('permissions')->where('name', self::GRADES_PERMISSIONS[1])->delete();
        $writes = [];
        foreach (['2', '3', '4'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version4History());
        $this->assertNull($this->marker(self::GRADES_UPGRADE));
        $this->assertDatabaseCount('permission_role', 8);
        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
    }

    public function test_version_5_rejects_a_mismatched_live_database_identity(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->once()->andReturn(config('database.connections.pgsql'));
        $connection->shouldReceive('selectOne')->once()
            ->withArgs(fn (string $sql, array $bindings, bool $read): bool => str_contains($sql, 'current_database()') && ! $read)
            ->andReturn((object) ['db' => 'unapproved_target']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->upgradeCommand(['--to' => '5'])->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)->run();
    }

    public function test_version_5_requires_the_exact_administrator_email_and_explicit_confirmation(): void
    {
        $this->upgradedToVersion4();
        $history = $this->version4History();
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '5'])->expectsQuestion('Confirm the existing administrator email', 'wrong@example.test')
            ->expectsOutput('The administrator email confirmation does not match.')->assertExitCode(Command::FAILURE)->run();
        $this->upgradeCommand(['--to' => '5'])->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM_GRADES, 'no')->expectsOutput('The permission upgrade was not confirmed.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertNoGradesUpgrade();
        $this->assertEquals($history, $this->version4History());
    }

    public function test_version_5_rolls_back_both_definitions_and_grants_when_its_marker_write_fails(): void
    {
        $this->upgradedToVersion4();
        $history = $this->version4History();
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"') && in_array(self::GRADES_UPGRADE, $bindings, true)) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                DB::select('SELECT 1 / 0');
            }
        });

        $this->confirmUpgrade(5)->expectsOutput('The permission upgrade failed during a database operation.')
            ->doesntExpectOutputToContain('division by zero')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([12, 12], $observedCounts);
        $this->assertDatabaseCount('permissions', 10);
        $this->assertDatabaseCount('permission_role', 10);
        $this->assertNoGradesUpgrade();
        $this->assertEquals($history, $this->version4History());
    }

    public function test_version_5_rejects_real_postgresql_lock_contention_without_writes(): void
    {
        $role = $this->activatedAdministrator()->roles()->sole();
        $this->recordUpgradeFixture($role, 2);
        $this->recordUpgradeFixture($role, 3);
        $this->recordUpgradeFixture($role, 4);
        $history = $this->version4History();
        $this->assertUpgradeBlockedByConcurrentLock(5);

        $this->assertDatabaseCount('permissions', 10);
        $this->assertDatabaseCount('permission_role', 10);
        $this->assertNoGradesUpgrade();
        $this->assertEquals($history, $this->version4History());
    }

    public function test_version_5_refuses_conflicting_marker_flags_and_school_settings_keeps_it_private(): void
    {
        $administrator = $this->upgradedToVersion4();
        $this->confirmUpgrade(5)->assertSuccessful()->run();
        DB::table('school_settings')->where('key', self::GRADES_UPGRADE)->update(['is_public' => true, 'is_system' => false]);
        $marker = $this->marker(self::GRADES_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '5'])->expectsOutput('The existing version 5 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
        $this->putJson('/api/school/settings', ['data' => [self::GRADES_UPGRADE => 'changed']])->assertUnprocessable();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::GRADES_UPGRADE));
    }

    public function test_version_6_grants_only_section_permissions_and_repeating_it_does_not_write(): void
    {
        $administrator = $this->upgradedToVersion5();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $teacher = Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        $other->roles()->attach($teacher);
        DB::table('school_settings')->insert(['key' => 'academic.terms_count', 'value' => '2', 'type' => 'integer', 'group' => 'academic']);
        DB::table('educational_stages')->insert(['code' => 'primary', 'name_ar' => 'الابتدائية', 'display_order' => 1]);
        $tables = ['users', 'roles', 'role_user', 'educational_stages'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->get()->all();
        }
        $settings = DB::table('school_settings')->orderBy('id')->get()->all();
        $permissions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();

        $this->confirmUpgrade(6)
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('System role school_admin (ID '.$role->id.').')
            ->expectsOutput('Current role member: '.self::EMAIL)
            ->expectsOutput('New permissions: academic.sections.view, academic.sections.manage')
            ->expectsOutput('Permission catalog version 6 was applied.')
            ->assertSuccessful()->run();

        $this->assertDatabaseCount('permissions', 14);
        $this->assertDatabaseCount('permission_role', 14);
        foreach ($tables as $table) {
            $this->assertEqualsCanonicalizing($before[$table], DB::table($table)->get()->all());
        }
        $this->assertEquals($settings, DB::table('school_settings')->where('key', '<>', self::SECTIONS_UPGRADE)->orderBy('id')->get()->all());
        $this->assertEquals($permissions, DB::table('permissions')->whereNotIn('name', self::SECTIONS_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($permissions, 'id'))->orderBy('permission_id')->get()->all());

        $definitions = config('school_rbac_upgrades.6.permissions');
        $ids = [];
        foreach (self::SECTIONS_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'academic', ...$definitions[$name]]);
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }

        $marker = $this->marker(self::SECTIONS_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $appliedAt = DB::scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL);
        $this->assertEquals([
            'source_version' => 5, 'target_version' => 6, 'role_id' => $role->id, 'role_name' => 'school_admin',
            'permissions' => $ids, 'applied_at' => $appliedAt,
        ], json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR));

        $writes = [];
        $this->recordWrites($writes);
        $this->upgradeCommand(['--to' => '6'])->expectsOutput('Permission catalog version 6 is already applied.')
            ->assertSuccessful()->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::SECTIONS_UPGRADE));
    }

    public function test_version_6_requires_valid_version_5_history(): void
    {
        $this->upgradedToVersion4();
        $this->upgradeCommand(['--to' => '6'])->expectsOutput('Permission catalog version 5 must be applied before version 6.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoSectionsUpgrade();

        $this->confirmUpgrade(5)->assertSuccessful()->run();
        $record = json_decode($this->marker(self::GRADES_UPGRADE)->value, true, flags: JSON_THROW_ON_ERROR);
        $record['source_version'] = 3;
        DB::table('school_settings')->where('key', self::GRADES_UPGRADE)->update(['value' => json_encode($record, JSON_THROW_ON_ERROR)]);
        $history = $this->version5History();

        $this->upgradeCommand(['--to' => '6'])->expectsOutput('The existing version 5 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertEquals($history, $this->version5History());
        $this->assertDatabaseCount('permissions', 12);
        $this->assertDatabaseCount('permission_role', 12);
        $this->assertNoSectionsUpgrade();
    }

    public function test_version_6_rejects_a_replacement_or_an_additional_system_role_member(): void
    {
        $administrator = $this->upgradedToVersion5();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $other->roles()->attach($role);
        $message = 'Expected the version 1 administrator to be the sole member of the system school_admin role.';

        $this->upgradeCommand(['--to' => '6'])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoSectionsUpgrade();

        $administrator->roles()->detach($role);
        $this->upgradeCommand(['--to' => '6'])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();

        $this->assertDatabaseHas('role_user', ['role_id' => $role->id, 'user_id' => $other->id]);
        $this->assertDatabaseCount('role_user', 1);
        $this->assertDatabaseCount('permission_role', 12);
        $this->assertNoSectionsUpgrade();
    }

    public function test_version_6_does_not_restore_revoked_historical_or_version_6_grants(): void
    {
        $administrator = $this->upgradedToVersion5();
        $role = $administrator->roles()->sole();
        $revoked = ['school.profile.view', self::NAMES[0], self::TERMS_PERMISSIONS[0], self::STAGES_PERMISSIONS[0], self::GRADES_PERMISSIONS[0]];
        $role->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = $this->version5History();

        $this->confirmUpgrade(6)->expectsOutput('Version 1 grants present: 3/4.')
            ->expectsOutput('Version 2 grants present: 1/2.')->expectsOutput('Version 3 grants present: 1/2.')
            ->expectsOutput('Version 4 grants present: 1/2.')->expectsOutput('Version 5 grants present: 1/2.')
            ->assertSuccessful()->run();
        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::SECTIONS_PERMISSIONS[0]));
        $this->assertDatabaseCount('permission_role', 9);

        $role->permissions()->detach(Permission::query()->where('name', self::SECTIONS_PERMISSIONS[0])->sole());
        $marker = $this->marker(self::SECTIONS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '6'])
            ->expectsOutput('Permission catalog version 6 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version5History());
        $this->assertEquals($marker, $this->marker(self::SECTIONS_UPGRADE));
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::SECTIONS_PERMISSIONS[0]));
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::SECTIONS_PERMISSIONS[1]));
    }

    public function test_version_6_refuses_a_partial_unrecorded_permission_and_grant(): void
    {
        $role = $this->upgradedToVersion5()->roles()->sole();
        $name = self::SECTIONS_PERMISSIONS[0];
        $permission = Permission::query()->forceCreate([
            'name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.6.permissions')[$name],
        ]);
        $role->permissions()->attach($permission);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '6'])->expectsOutput('The existing version 6 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertDatabaseCount('permissions', 13);
        $this->assertDatabaseCount('permission_role', 13);
        $this->assertDatabaseHas('permission_role', ['role_id' => $role->id, 'permission_id' => $permission->id]);
        $this->assertDatabaseMissing('permissions', ['name' => self::SECTIONS_PERMISSIONS[1]]);
        $this->assertNull($this->marker(self::SECTIONS_UPGRADE));
    }

    public function test_older_upgrades_refuse_when_complete_or_partial_version_6_state_exists(): void
    {
        $administrator = $this->upgradedToVersion5();
        $this->confirmUpgrade(6)->assertSuccessful()->run();
        $revoked = [self::NAMES[0], self::TERMS_PERMISSIONS[0], self::STAGES_PERMISSIONS[0], self::GRADES_PERMISSIONS[0]];
        $administrator->roles()->sole()->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = $this->version5History();
        $marker = $this->marker(self::SECTIONS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);
        $message = 'Version 6 permission state exists. Use --to=6 to inspect the newer upgrade.';

        foreach (['2', '3', '4', '5'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::SECTIONS_UPGRADE));

        DB::table('school_settings')->where('key', self::SECTIONS_UPGRADE)->delete();
        DB::table('permissions')->where('name', self::SECTIONS_PERMISSIONS[1])->delete();
        $writes = [];
        foreach (['2', '3', '4', '5'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version5History());
        $this->assertNull($this->marker(self::SECTIONS_UPGRADE));
        $this->assertDatabaseCount('permission_role', 9);
        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
    }

    public function test_version_6_rejects_a_mismatched_live_database_identity(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->once()->andReturn(config('database.connections.pgsql'));
        $connection->shouldReceive('selectOne')->once()
            ->withArgs(fn (string $sql, array $bindings, bool $read): bool => str_contains($sql, 'current_database()') && ! $read)
            ->andReturn((object) ['db' => 'unapproved_target']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->upgradeCommand(['--to' => '6'])->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)->run();
    }

    public function test_version_6_requires_the_exact_administrator_email_and_explicit_confirmation(): void
    {
        $this->upgradedToVersion5();
        $history = $this->version5History();
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '6'])->expectsQuestion('Confirm the existing administrator email', 'wrong@example.test')
            ->expectsOutput('The administrator email confirmation does not match.')->assertExitCode(Command::FAILURE)->run();
        $this->upgradeCommand(['--to' => '6'])->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM_SECTIONS, 'no')->expectsOutput('The permission upgrade was not confirmed.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertNoSectionsUpgrade();
        $this->assertEquals($history, $this->version5History());
    }

    public function test_version_6_rolls_back_both_definitions_and_grants_when_its_marker_write_fails(): void
    {
        $this->upgradedToVersion5();
        $history = $this->version5History();
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"') && in_array(self::SECTIONS_UPGRADE, $bindings, true)) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                DB::select('SELECT 1 / 0');
            }
        });

        $this->confirmUpgrade(6)->expectsOutput('The permission upgrade failed during a database operation.')
            ->doesntExpectOutputToContain('division by zero')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([14, 14], $observedCounts);
        $this->assertDatabaseCount('permissions', 12);
        $this->assertDatabaseCount('permission_role', 12);
        $this->assertNoSectionsUpgrade();
        $this->assertEquals($history, $this->version5History());
    }

    public function test_version_6_rejects_real_postgresql_lock_contention_without_writes(): void
    {
        $role = $this->activatedAdministrator()->roles()->sole();
        foreach ([2, 3, 4, 5] as $version) {
            $this->recordUpgradeFixture($role, $version);
        }
        $history = $this->version5History();
        $this->assertUpgradeBlockedByConcurrentLock(6);

        $this->assertDatabaseCount('permissions', 12);
        $this->assertDatabaseCount('permission_role', 12);
        $this->assertNoSectionsUpgrade();
        $this->assertEquals($history, $this->version5History());
    }

    public function test_version_6_refuses_conflicting_marker_flags_and_school_settings_keeps_it_private(): void
    {
        $administrator = $this->upgradedToVersion5();
        $this->confirmUpgrade(6)->assertSuccessful()->run();
        DB::table('school_settings')->where('key', self::SECTIONS_UPGRADE)->update(['is_public' => true, 'is_system' => false]);
        $marker = $this->marker(self::SECTIONS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '6'])->expectsOutput('The existing version 6 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
        $this->putJson('/api/school/settings', ['data' => [self::SECTIONS_UPGRADE => 'changed']])->assertUnprocessable();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::SECTIONS_UPGRADE));
    }

    public function test_version_7_uses_the_canonical_command_and_grants_only_the_two_student_permissions(): void
    {
        $commands = Artisan::all();
        $this->assertArrayHasKey('school:upgrade-permissions', $commands);
        $this->assertArrayNotHasKey('school', $commands);
        $this->assertSame([], $commands['school:upgrade-permissions']->getAliases());

        $administrator = $this->upgradedToVersion6();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'Unchanged school']);
        DB::table('students')->insert(['student_number' => 'TEST-V7-001', 'name_ar' => 'طالب اختبار']);
        $profile = DB::table('school_profile')->sole();
        $student = DB::table('students')->sole();
        $history = $this->version6History();
        $definitions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();
        $writes = [];
        $this->recordWrites($writes);

        $this->confirmUpgrade(7)
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('System role school_admin (ID '.$role->id.').')
            ->expectsOutput('Current role member: '.self::EMAIL)
            ->expectsOutput('New permissions: academic.students.view, academic.students.manage')
            ->expectsOutput('Permission catalog version 7 was applied.')
            ->assertSuccessful()->run();

        $this->assertSame([
            'insert into "public"."permissions"',
            'insert into "public"."permissions"',
            'insert into "public"."permission_role"',
            'insert into "public"."school_settings"',
        ], array_map(fn (string $sql): string|false => strstr($sql, ' (', true), $writes));
        $this->assertDatabaseCount('permissions', 16);
        $this->assertDatabaseCount('permission_role', 16);
        $this->assertEquals($definitions, DB::table('permissions')->whereNotIn('name', self::STUDENTS_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($definitions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertEquals($history, $this->version6History());
        $this->assertEquals($profile, DB::table('school_profile')->sole());
        $this->assertEquals($student, DB::table('students')->sole());

        $ids = [];
        foreach (self::STUDENTS_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.7.permissions')[$name]]);
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }

        $marker = $this->marker(self::STUDENTS_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $appliedAt = DB::scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL);
        $this->assertEquals([
            'source_version' => 6, 'target_version' => 7, 'role_id' => $role->id, 'role_name' => 'school_admin',
            'permissions' => $ids, 'applied_at' => $appliedAt,
        ], json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR));

        $writes = [];
        $this->upgradeCommand(['--to' => '7'])->expectsOutput('Permission catalog version 7 is already applied.')
            ->assertSuccessful()->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::STUDENTS_UPGRADE));
        $this->assertEquals($history, $this->version6History());
    }

    public function test_version_7_requires_valid_version_6_history(): void
    {
        $this->upgradedToVersion5();
        $this->upgradeCommand(['--to' => '7'])->expectsOutput('Permission catalog version 6 must be applied before version 7.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoStudentsUpgrade();

        $this->confirmUpgrade(6)->assertSuccessful()->run();
        $record = json_decode($this->marker(self::SECTIONS_UPGRADE)->value, true, flags: JSON_THROW_ON_ERROR);
        $record['source_version'] = 4;
        DB::table('school_settings')->where('key', self::SECTIONS_UPGRADE)->update(['value' => json_encode($record, JSON_THROW_ON_ERROR)]);
        $history = $this->version6History();
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '7'])->expectsOutput('The existing version 6 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version6History());
        $this->assertNoStudentsUpgrade();
    }

    public function test_version_7_rejects_a_replacement_or_an_additional_system_role_member(): void
    {
        $administrator = $this->upgradedToVersion6();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $other->roles()->attach($role);
        $message = 'Expected the version 1 administrator to be the sole member of the system school_admin role.';

        $this->upgradeCommand(['--to' => '7'])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoStudentsUpgrade();

        $administrator->roles()->detach($role);
        $this->upgradeCommand(['--to' => '7'])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();

        $this->assertDatabaseHas('role_user', ['role_id' => $role->id, 'user_id' => $other->id]);
        $this->assertDatabaseCount('role_user', 1);
        $this->assertDatabaseCount('permission_role', 14);
        $this->assertNoStudentsUpgrade();
    }

    public function test_version_7_does_not_restore_revoked_historical_or_version_7_grants(): void
    {
        $administrator = $this->upgradedToVersion6();
        $role = $administrator->roles()->sole();
        $revoked = [
            'school.profile.view', self::NAMES[0], self::TERMS_PERMISSIONS[0], self::STAGES_PERMISSIONS[0],
            self::GRADES_PERMISSIONS[0], self::SECTIONS_PERMISSIONS[0],
        ];
        $role->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = $this->version6History();

        $this->confirmUpgrade(7)->expectsOutput('Version 1 grants present: 3/4.')
            ->expectsOutput('Version 6 grants present: 1/2.')->assertSuccessful()->run();
        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
        $this->assertDatabaseCount('permission_role', 10);

        $role->permissions()->detach(Permission::query()->where('name', self::STUDENTS_PERMISSIONS[0])->sole());
        $marker = $this->marker(self::STUDENTS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '7'])
            ->expectsOutput('Permission catalog version 7 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version6History());
        $this->assertEquals($marker, $this->marker(self::STUDENTS_UPGRADE));
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::STUDENTS_PERMISSIONS[0]));
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::STUDENTS_PERMISSIONS[1]));
    }

    public function test_version_7_refuses_a_partial_unrecorded_permission_and_grant(): void
    {
        $role = $this->upgradedToVersion6()->roles()->sole();
        $name = self::STUDENTS_PERMISSIONS[0];
        $permission = Permission::query()->forceCreate([
            'name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.7.permissions')[$name],
        ]);
        $role->permissions()->attach($permission);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '7'])->expectsOutput('The existing version 7 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertDatabaseCount('permissions', 15);
        $this->assertDatabaseCount('permission_role', 15);
        $this->assertDatabaseHas('permission_role', ['role_id' => $role->id, 'permission_id' => $permission->id]);
        $this->assertDatabaseMissing('permissions', ['name' => self::STUDENTS_PERMISSIONS[1]]);
        $this->assertNull($this->marker(self::STUDENTS_UPGRADE));
    }

    public function test_older_upgrades_refuse_when_complete_or_partial_version_7_state_exists(): void
    {
        $this->upgradedToVersion6();
        $this->confirmUpgrade(7)->assertSuccessful()->run();
        $history = $this->version6History();
        $marker = $this->marker(self::STUDENTS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);
        $message = 'Version 7 permission state exists. Use --to=7 to inspect the newer upgrade.';

        foreach (['2', '3', '4', '5', '6'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::STUDENTS_UPGRADE));

        DB::table('school_settings')->where('key', self::STUDENTS_UPGRADE)->delete();
        DB::table('permissions')->where('name', self::STUDENTS_PERMISSIONS[1])->delete();
        $writes = [];
        foreach (['2', '3', '4', '5', '6'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version6History());
        $this->assertNull($this->marker(self::STUDENTS_UPGRADE));
        $this->assertDatabaseCount('permission_role', 15);
    }

    public function test_version_7_rejects_a_mismatched_live_database_identity(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->once()->andReturn(config('database.connections.pgsql'));
        $connection->shouldReceive('selectOne')->once()
            ->withArgs(fn (string $sql, array $bindings, bool $read): bool => str_contains($sql, 'current_database()') && ! $read)
            ->andReturn((object) ['db' => 'unapproved_target']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->upgradeCommand(['--to' => '7'])->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)->run();
    }

    public function test_version_7_requires_the_exact_administrator_email_and_explicit_confirmation(): void
    {
        $this->upgradedToVersion6();
        $history = $this->version6History();
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '7', '--no-interaction' => true])
            ->expectsOutput('The permission upgrade requires interactive confirmation.')->assertExitCode(Command::FAILURE)->run();
        $this->upgradeCommand(['--to' => '7'])->expectsQuestion('Confirm the existing administrator email', 'wrong@example.test')
            ->expectsOutput('The administrator email confirmation does not match.')->assertExitCode(Command::FAILURE)->run();
        $this->upgradeCommand(['--to' => '7'])->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM_STUDENTS, 'no')->expectsOutput('The permission upgrade was not confirmed.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertNoStudentsUpgrade();
        $this->assertEquals($history, $this->version6History());
    }

    public function test_version_7_rolls_back_both_definitions_and_grants_when_its_marker_write_fails(): void
    {
        $this->upgradedToVersion6();
        $history = $this->version6History();
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"') && in_array(self::STUDENTS_UPGRADE, $bindings, true)) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                DB::select('SELECT 1 / 0');
            }
        });

        $this->confirmUpgrade(7)->expectsOutput('The permission upgrade failed during a database operation.')
            ->doesntExpectOutputToContain('division by zero')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([16, 16], $observedCounts);
        $this->assertDatabaseCount('permissions', 14);
        $this->assertDatabaseCount('permission_role', 14);
        $this->assertNoStudentsUpgrade();
        $this->assertEquals($history, $this->version6History());
    }

    public function test_version_7_rejects_real_postgresql_lock_contention_without_writes(): void
    {
        $role = $this->activatedAdministrator()->roles()->sole();
        foreach ([2, 3, 4, 5, 6] as $version) {
            $this->recordUpgradeFixture($role, $version);
        }
        $history = $this->version6History();
        $writes = [];
        $this->recordWrites($writes);

        $this->assertUpgradeBlockedByConcurrentLock(7);

        $this->assertSame([], $writes);
        $this->assertDatabaseCount('permissions', 14);
        $this->assertDatabaseCount('permission_role', 14);
        $this->assertNoStudentsUpgrade();
        $this->assertEquals($history, $this->version6History());
    }

    public function test_version_7_refuses_conflicting_marker_flags_and_school_settings_keeps_it_private(): void
    {
        $administrator = $this->upgradedToVersion6();
        $this->confirmUpgrade(7)->assertSuccessful()->run();
        $marker = $this->marker(self::STUDENTS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);
        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
        $this->putJson('/api/school/settings', ['data' => [self::STUDENTS_UPGRADE => 'changed']])->assertUnprocessable();
        $this->patchJson('/api/school/settings', ['data' => [self::STUDENTS_UPGRADE => 'changed']])->assertMethodNotAllowed();
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::STUDENTS_UPGRADE));

        DB::table('school_settings')->where('key', self::STUDENTS_UPGRADE)->update(['is_public' => true, 'is_system' => false]);
        $marker = $this->marker(self::STUDENTS_UPGRADE);
        $writes = [];

        $this->upgradeCommand(['--to' => '7'])->expectsOutput('The existing version 7 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->getJson('/api/school/settings')->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::STUDENTS_UPGRADE));
    }

    public function test_version_8_uses_the_canonical_command_and_grants_only_the_two_enrollment_permissions(): void
    {
        $commands = Artisan::all();
        $this->assertArrayHasKey('school:upgrade-permissions', $commands);
        $this->assertArrayNotHasKey('school', $commands);
        $this->assertSame([], $commands['school:upgrade-permissions']->getAliases());

        $administrator = $this->upgradedToVersion7();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $other->roles()->attach(Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']));
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'Unchanged school']);
        DB::table('students')->insert(['student_number' => 'TEST-V8-001', 'name_ar' => 'طالب اختبار']);
        $profile = DB::table('school_profile')->sole();
        $student = DB::table('students')->sole();
        $history = $this->version7History();
        $definitions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();
        $writes = [];
        $this->recordWrites($writes);

        $this->confirmUpgrade(8)
            ->expectsOutput('Verified PostgreSQL database school_platform_test on 127.0.0.1:5432 (schema public).')
            ->expectsOutput('System role school_admin (ID '.$role->id.').')
            ->expectsOutput('Current role member: '.self::EMAIL)
            ->expectsOutput('New permissions: academic.enrollments.view, academic.enrollments.manage')
            ->expectsOutput('Permission catalog version 8 was applied.')
            ->assertSuccessful()->run();

        $this->assertSame([
            'insert into "public"."permissions"',
            'insert into "public"."permissions"',
            'insert into "public"."permission_role"',
            'insert into "public"."school_settings"',
        ], array_map(fn (string $sql): string|false => strstr($sql, ' (', true), $writes));
        $this->assertDatabaseCount('permissions', 18);
        $this->assertDatabaseCount('permission_role', 18);
        $this->assertEquals($definitions, DB::table('permissions')->whereNotIn('name', self::ENROLLMENTS_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($definitions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertEquals($history, $this->version7History());
        $this->assertEquals($profile, DB::table('school_profile')->sole());
        $this->assertEquals($student, DB::table('students')->sole());

        $ids = [];
        foreach (self::ENROLLMENTS_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.8.permissions')[$name]]);
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }

        $marker = $this->marker(self::ENROLLMENTS_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $appliedAt = DB::scalar(<<<'SQL'
            SELECT to_char(transaction_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"')
            SQL);
        $this->assertEquals([
            'source_version' => 7, 'target_version' => 8, 'role_id' => $role->id, 'role_name' => 'school_admin',
            'permissions' => $ids, 'applied_at' => $appliedAt,
        ], json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR));

        $writes = [];
        $this->upgradeCommand(['--to' => '8'])->expectsOutput('Permission catalog version 8 is already applied.')
            ->assertSuccessful()->run();

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::ENROLLMENTS_UPGRADE));
        $this->assertEquals($history, $this->version7History());
    }

    public function test_version_8_requires_valid_version_7_history(): void
    {
        $this->upgradedToVersion6();
        $this->upgradeCommand(['--to' => '8'])->expectsOutput('Permission catalog version 7 must be applied before version 8.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoEnrollmentsUpgrade();

        $this->confirmUpgrade(7)->assertSuccessful()->run();
        $record = json_decode($this->marker(self::STUDENTS_UPGRADE)->value, true, flags: JSON_THROW_ON_ERROR);
        $record['source_version'] = 5;
        DB::table('school_settings')->where('key', self::STUDENTS_UPGRADE)->update(['value' => json_encode($record, JSON_THROW_ON_ERROR)]);
        $history = $this->version7History();
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '8'])->expectsOutput('The existing version 7 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version7History());
        $this->assertNoEnrollmentsUpgrade();
    }

    public function test_version_8_requires_the_system_role_and_the_original_administrator_as_its_only_member(): void
    {
        $administrator = $this->upgradedToVersion7();
        $role = $administrator->roles()->sole();
        DB::table('roles')->where('id', $role->id)->update(['is_system' => false]);
        $this->upgradeCommand(['--to' => '8'])->expectsOutput('The expected system school_admin role is missing or invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNoEnrollmentsUpgrade();
        DB::table('roles')->where('id', $role->id)->update(['is_system' => true]);

        $other = User::factory()->create();
        $other->roles()->attach($role);
        $message = 'Expected the version 1 administrator to be the sole member of the system school_admin role.';

        $this->upgradeCommand(['--to' => '8'])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        $this->assertNoEnrollmentsUpgrade();
        $administrator->roles()->detach($role);
        $this->upgradeCommand(['--to' => '8'])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();

        $this->assertDatabaseHas('role_user', ['role_id' => $role->id, 'user_id' => $other->id]);
        $this->assertDatabaseCount('role_user', 1);
        $this->assertDatabaseCount('permission_role', 16);
        $this->assertNoEnrollmentsUpgrade();
    }

    public function test_version_8_does_not_restore_revoked_historical_or_version_8_grants(): void
    {
        $administrator = $this->upgradedToVersion7();
        $role = $administrator->roles()->sole();
        $revoked = [
            'school.profile.view', self::NAMES[0], self::TERMS_PERMISSIONS[0], self::STAGES_PERMISSIONS[0],
            self::GRADES_PERMISSIONS[0], self::SECTIONS_PERMISSIONS[0], self::STUDENTS_PERMISSIONS[0],
        ];
        $role->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $history = $this->version7History();

        $this->confirmUpgrade(8)->expectsOutput('Version 1 grants present: 3/4.')
            ->expectsOutput('Version 7 grants present: 1/2.')->assertSuccessful()->run();
        foreach ($revoked as $name) {
            $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $name));
        }
        $this->assertDatabaseCount('permission_role', 11);

        $role->permissions()->detach(Permission::query()->where('name', self::ENROLLMENTS_PERMISSIONS[0])->sole());
        $marker = $this->marker(self::ENROLLMENTS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '8'])
            ->expectsOutput('Permission catalog version 8 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version7History());
        $this->assertEquals($marker, $this->marker(self::ENROLLMENTS_UPGRADE));
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::ENROLLMENTS_PERMISSIONS[0]));
        $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', self::ENROLLMENTS_PERMISSIONS[1]));
    }

    public function test_version_8_refuses_a_partial_unrecorded_permission_and_grant(): void
    {
        $role = $this->upgradedToVersion7()->roles()->sole();
        $name = self::ENROLLMENTS_PERMISSIONS[0];
        $permission = Permission::query()->forceCreate([
            'name' => $name, 'group' => 'academic', ...config('school_rbac_upgrades.8.permissions')[$name],
        ]);
        $role->permissions()->attach($permission);
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '8'])->expectsOutput('The existing version 8 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertDatabaseCount('permissions', 17);
        $this->assertDatabaseCount('permission_role', 17);
        $this->assertDatabaseHas('permission_role', ['role_id' => $role->id, 'permission_id' => $permission->id]);
        $this->assertDatabaseMissing('permissions', ['name' => self::ENROLLMENTS_PERMISSIONS[1]]);
        $this->assertNull($this->marker(self::ENROLLMENTS_UPGRADE));
    }

    public function test_older_upgrades_refuse_when_complete_or_partial_version_8_state_exists(): void
    {
        $this->upgradedToVersion7();
        $this->confirmUpgrade(8)->assertSuccessful()->run();
        $history = $this->version7History();
        $marker = $this->marker(self::ENROLLMENTS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);
        $message = 'Version 8 permission state exists. Use --to=8 to inspect the newer upgrade.';

        foreach (['2', '3', '4', '5', '6', '7'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::ENROLLMENTS_UPGRADE));

        DB::table('school_settings')->where('key', self::ENROLLMENTS_UPGRADE)->delete();
        DB::table('permissions')->where('name', self::ENROLLMENTS_PERMISSIONS[1])->delete();
        $writes = [];
        foreach (['2', '3', '4', '5', '6', '7'] as $version) {
            $this->upgradeCommand(['--to' => $version])->expectsOutput($message)->assertExitCode(Command::FAILURE)->run();
        }

        $this->assertSame([], $writes);
        $this->assertEquals($history, $this->version7History());
        $this->assertNull($this->marker(self::ENROLLMENTS_UPGRADE));
        $this->assertDatabaseCount('permission_role', 17);
    }

    public function test_version_8_rejects_a_mismatched_live_database_identity(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getConfig')->once()->andReturn(config('database.connections.pgsql'));
        $connection->shouldReceive('selectOne')->once()
            ->withArgs(fn (string $sql, array $bindings, bool $read): bool => str_contains($sql, 'current_database()') && ! $read)
            ->andReturn((object) ['db' => 'unapproved_target']);
        DB::shouldReceive('connection')->once()->with('pgsql')->andReturn($connection);

        $this->upgradeCommand(['--to' => '8'])->expectsOutput('The live PostgreSQL session does not match the approved target.')
            ->assertExitCode(Command::FAILURE)->run();
    }

    public function test_version_8_requires_the_exact_administrator_email_and_explicit_confirmation(): void
    {
        $this->upgradedToVersion7();
        $history = $this->version7History();
        $writes = [];
        $this->recordWrites($writes);

        $this->upgradeCommand(['--to' => '8', '--no-interaction' => true])
            ->expectsOutput('The permission upgrade requires interactive confirmation.')->assertExitCode(Command::FAILURE)->run();
        $this->upgradeCommand(['--to' => '8'])->expectsQuestion('Confirm the existing administrator email', 'wrong@example.test')
            ->expectsOutput('The administrator email confirmation does not match.')->assertExitCode(Command::FAILURE)->run();
        $this->upgradeCommand(['--to' => '8'])->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(self::CONFIRM_ENROLLMENTS, 'no')->expectsOutput('The permission upgrade was not confirmed.')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([], $writes);
        $this->assertNoEnrollmentsUpgrade();
        $this->assertEquals($history, $this->version7History());
    }

    public function test_version_8_rolls_back_both_definitions_and_grants_when_its_marker_write_fails(): void
    {
        $this->upgradedToVersion7();
        $history = $this->version7History();
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"') && in_array(self::ENROLLMENTS_UPGRADE, $bindings, true)) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                DB::select('SELECT 1 / 0');
            }
        });

        $this->confirmUpgrade(8)->expectsOutput('The permission upgrade failed during a database operation.')
            ->doesntExpectOutputToContain('division by zero')
            ->assertExitCode(Command::FAILURE)->run();

        $this->assertSame([18, 18], $observedCounts);
        $this->assertDatabaseCount('permissions', 16);
        $this->assertDatabaseCount('permission_role', 16);
        $this->assertNoEnrollmentsUpgrade();
        $this->assertEquals($history, $this->version7History());
    }

    public function test_version_8_rejects_real_postgresql_lock_contention_without_writes(): void
    {
        $role = $this->activatedAdministrator()->roles()->sole();
        foreach ([2, 3, 4, 5, 6, 7] as $version) {
            $this->recordUpgradeFixture($role, $version);
        }
        $history = $this->version7History();
        $writes = [];
        $this->recordWrites($writes);

        $this->assertUpgradeBlockedByConcurrentLock(8);

        $this->assertSame([], $writes);
        $this->assertDatabaseCount('permissions', 16);
        $this->assertDatabaseCount('permission_role', 16);
        $this->assertNoEnrollmentsUpgrade();
        $this->assertEquals($history, $this->version7History());
    }

    public function test_version_8_refuses_conflicting_marker_flags_and_school_settings_keeps_it_private(): void
    {
        $administrator = $this->upgradedToVersion7();
        $this->confirmUpgrade(8)->assertSuccessful()->run();
        $marker = $this->marker(self::ENROLLMENTS_UPGRADE);
        $writes = [];
        $this->recordWrites($writes);
        $this->actingAs($administrator, 'web')->getJson('/api/school/settings')
            ->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
        $this->putJson('/api/school/settings', ['data' => [self::ENROLLMENTS_UPGRADE => 'changed']])->assertUnprocessable();
        $this->patchJson('/api/school/settings', ['data' => [self::ENROLLMENTS_UPGRADE => 'changed']])->assertMethodNotAllowed();
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::ENROLLMENTS_UPGRADE));

        DB::table('school_settings')->where('key', self::ENROLLMENTS_UPGRADE)->update(['is_public' => true, 'is_system' => false]);
        $marker = $this->marker(self::ENROLLMENTS_UPGRADE);
        $writes = [];

        $this->upgradeCommand(['--to' => '8'])->expectsOutput('The existing version 8 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->getJson('/api/school/settings')->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);

        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::ENROLLMENTS_UPGRADE));
    }

    public function test_version_9_only_adds_guardian_grants_and_preserves_revocations_and_protected_markers(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $revoked = ['school.profile.view', self::ENROLLMENTS_PERMISSIONS[0]];
        $role->permissions()->detach(Permission::query()->whereIn('name', $revoked)->pluck('id')->all());
        $definitions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();
        $history = DB::table('school_settings')->orderBy('key')->get()->all();

        $this->confirmUpgrade(9)->expectsOutput('New permissions: academic.guardians.view, academic.guardians.manage')
            ->expectsOutput('Permission catalog version 9 was applied.')->assertSuccessful()->run();
        $this->assertDatabaseCount('permissions', count($definitions) + 2);
        $this->assertDatabaseCount('permission_role', count($grants) + 2);
        $this->assertEquals($definitions, DB::table('permissions')->whereNotIn('name', self::GUARDIANS_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($definitions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', self::GUARDIANS_UPGRADE)->orderBy('key')->get()->all());
        $ids = [];
        foreach (self::GUARDIANS_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }
        $marker = $this->marker(self::GUARDIANS_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $record = json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(8, $record['source_version']);
        $this->assertSame(9, $record['target_version']);
        $this->assertSame($ids, $record['permissions']);
        $this->actingAs($administrator, 'web');
        $this->getJson('/api/school/settings')->assertOk()->assertExactJson(['data' => ['academic.terms_count' => null]]);
        $this->putJson('/api/school/settings', ['data' => [self::GUARDIANS_UPGRADE => 'changed']])->assertUnprocessable();

        $writes = [];
        $this->recordWrites($writes);
        $this->upgradeCommand(['--to' => '9'])->expectsOutput('Permission catalog version 9 is already applied.')->assertSuccessful()->run();
        $this->upgradeCommand(['--to' => '8'])->expectsOutput('Version 9 permission state exists. Use --to=9 to inspect the newer upgrade.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertSame([], $writes);
        $role->permissions()->detach($ids[self::GUARDIANS_PERMISSIONS[0]]);
        $writes = [];
        $this->upgradeCommand(['--to' => '9'])
            ->expectsOutput('Permission catalog version 9 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertSame([], $writes);
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::GUARDIANS_PERMISSIONS[0]));
        $this->assertEquals($marker, $this->marker(self::GUARDIANS_UPGRADE));
    }

    public function test_version_9_requires_a_valid_version_8_record(): void
    {
        $administrator = $this->administratorWithVersion8History();
        DB::table('school_settings')->where('key', self::ENROLLMENTS_UPGRADE)->update(['is_public' => true]);
        $history = $this->marker(self::ENROLLMENTS_UPGRADE);

        $this->upgradeCommand(['--to' => '9'])->expectsOutput('The existing version 8 permission state or upgrade record is invalid.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNull($this->marker(self::GUARDIANS_UPGRADE));
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::GUARDIANS_PERMISSIONS)->exists());
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', self::GUARDIANS_PERMISSIONS[0]));
        $this->assertEquals($history, $this->marker(self::ENROLLMENTS_UPGRADE));
    }

    public function test_version_9_rolls_back_permissions_and_grants_if_the_marker_write_fails(): void
    {
        $this->administratorWithVersion8History();
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"') && in_array(self::GUARDIANS_UPGRADE, $bindings, true)) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                DB::select('SELECT 1 / 0');
            }
        });

        $this->confirmUpgrade(9)->expectsOutput('The permission upgrade failed during a database operation.')
            ->doesntExpectOutputToContain('division by zero')->assertExitCode(Command::FAILURE)->run();
        $this->assertSame([20, 20], $observedCounts);
        $this->assertDatabaseCount('permissions', 18);
        $this->assertDatabaseCount('permission_role', 18);
        $this->assertEquals($history, DB::table('school_settings')->orderBy('key')->get()->all());
    }

    public function test_version_10_requires_v9_and_grants_only_teacher_permissions_without_restoring_revocations(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        $other = User::factory()->create();
        $this->upgradeCommand(['--to' => '10'])->expectsOutput('Permission catalog version 9 must be applied before version 10.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNull($this->marker(self::TEACHERS_UPGRADE));
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::TEACHERS_PERMISSIONS)->exists());

        $this->recordUpgradeFixture($role, 9);
        $revoked = Permission::query()->where('name', self::GUARDIANS_PERMISSIONS[0])->sole();
        $role->permissions()->detach($revoked);
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $definitions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();

        $this->confirmUpgrade(10)->expectsOutput('New permissions: academic.teachers.view, academic.teachers.manage')
            ->expectsOutput('Permission catalog version 10 was applied.')->assertSuccessful()->run();
        $this->assertDatabaseCount('permissions', count($definitions) + 2);
        $this->assertDatabaseCount('permission_role', count($grants) + 2);
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', self::TEACHERS_UPGRADE)->orderBy('key')->get()->all());
        $this->assertEquals($definitions, DB::table('permissions')->whereNotIn('name', self::TEACHERS_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($definitions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));

        $ids = [];
        foreach (self::TEACHERS_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }
        $marker = $this->marker(self::TEACHERS_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $record = json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(9, $record['source_version']);
        $this->assertSame(10, $record['target_version']);
        $this->assertSame($ids, $record['permissions']);

        $writes = [];
        $this->recordWrites($writes);
        $this->upgradeCommand(['--to' => '10'])->expectsOutput('Permission catalog version 10 is already applied.')->assertSuccessful()->run();
        $this->upgradeCommand(['--to' => '9'])->expectsOutput('Version 10 permission state exists. Use --to=10 to inspect the newer upgrade.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::TEACHERS_UPGRADE));
    }

    public function test_version_10_rolls_back_its_permissions_and_grants_if_the_marker_write_fails(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $this->recordUpgradeFixture($administrator->roles()->sole(), 9);
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $observedCounts = null;
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$observedCounts): void {
            if (str_starts_with($sql, 'insert into "public"."school_settings"') && in_array(self::TEACHERS_UPGRADE, $bindings, true)) {
                $observedCounts = [DB::table('permissions')->count(), DB::table('permission_role')->count()];
                DB::select('SELECT 1 / 0');
            }
        });

        $this->confirmUpgrade(10)->expectsOutput('The permission upgrade failed during a database operation.')
            ->doesntExpectOutputToContain('division by zero')->assertExitCode(Command::FAILURE)->run();
        $this->assertSame([22, 22], $observedCounts);
        $this->assertDatabaseCount('permissions', 20);
        $this->assertDatabaseCount('permission_role', 20);
        $this->assertEquals($history, DB::table('school_settings')->orderBy('key')->get()->all());
    }

    public function test_version_11_requires_v10_and_only_grants_subject_permissions_without_restoring_revocations(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        $this->recordUpgradeFixture($role, 9);
        $this->upgradeCommand(['--to' => '11'])->expectsOutput('Permission catalog version 10 must be applied before version 11.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNull($this->marker(self::SUBJECTS_UPGRADE));
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::SUBJECTS_PERMISSIONS)->exists());

        $this->recordUpgradeFixture($role, 10);
        $revoked = Permission::query()->where('name', self::TEACHERS_PERMISSIONS[0])->sole();
        $role->permissions()->detach($revoked);
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $definitions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();

        $this->confirmUpgrade(11)->expectsOutput('New permissions: academic.subjects.view, academic.subjects.manage')
            ->expectsOutput('Permission catalog version 11 was applied.')->assertSuccessful()->run();
        $this->assertDatabaseCount('permissions', count($definitions) + 2);
        $this->assertDatabaseCount('permission_role', count($grants) + 2);
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', self::SUBJECTS_UPGRADE)->orderBy('key')->get()->all());
        $this->assertEquals($definitions, DB::table('permissions')->whereNotIn('name', self::SUBJECTS_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($definitions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));
        $other = User::factory()->create();
        $ids = [];
        foreach (self::SUBJECTS_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }

        $marker = $this->marker(self::SUBJECTS_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $record = json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(10, $record['source_version']);
        $this->assertSame(11, $record['target_version']);
        $this->assertSame($ids, $record['permissions']);
        $writes = [];
        $this->recordWrites($writes);
        $this->upgradeCommand(['--to' => '11'])->expectsOutput('Permission catalog version 11 is already applied.')->assertSuccessful()->run();
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::SUBJECTS_UPGRADE));
    }

    public function test_version_12_requires_v11_and_only_grants_curriculum_permissions_without_restoring_revocations(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        $this->recordUpgradeFixture($role, 9);
        $this->recordUpgradeFixture($role, 10);
        $this->upgradeCommand(['--to' => '12'])->expectsOutput('Permission catalog version 11 must be applied before version 12.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNull($this->marker(self::CURRICULUM_UPGRADE));
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::CURRICULUM_PERMISSIONS)->exists());

        $this->recordUpgradeFixture($role, 11);
        $revoked = Permission::query()->where('name', self::SUBJECTS_PERMISSIONS[0])->sole();
        $role->permissions()->detach($revoked);
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $definitions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();

        $this->confirmUpgrade(12)->expectsOutput('New permissions: academic.curriculum.view, academic.curriculum.manage')
            ->expectsOutput('Permission catalog version 12 was applied.')->assertSuccessful()->run();
        $this->assertDatabaseCount('permissions', count($definitions) + 2);
        $this->assertDatabaseCount('permission_role', count($grants) + 2);
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', self::CURRICULUM_UPGRADE)->orderBy('key')->get()->all());
        $this->assertEquals($definitions, DB::table('permissions')->whereNotIn('name', self::CURRICULUM_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($definitions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));

        $other = User::factory()->create();
        $ids = [];
        foreach (self::CURRICULUM_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }
        $marker = $this->marker(self::CURRICULUM_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $record = json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(11, $record['source_version']);
        $this->assertSame(12, $record['target_version']);
        $this->assertSame($ids, $record['permissions']);

        $writes = [];
        $this->recordWrites($writes);
        $this->upgradeCommand(['--to' => '12'])->expectsOutput('Permission catalog version 12 is already applied.')->assertSuccessful()->run();
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::CURRICULUM_UPGRADE));
    }

    public function test_version_13_requires_v12_and_grants_only_teacher_assignment_permissions_without_restoring_revocations(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        foreach (range(9, 11) as $version) {
            $this->recordUpgradeFixture($role, $version);
        }
        $this->upgradeCommand(['--to' => '13'])->expectsOutput('Permission catalog version 12 must be applied before version 13.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNull($this->marker(self::TEACHER_ASSIGNMENTS_UPGRADE));
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::TEACHER_ASSIGNMENTS_PERMISSIONS)->exists());

        $this->recordUpgradeFixture($role, 12);
        $revoked = Permission::query()->where('name', self::CURRICULUM_PERMISSIONS[0])->sole();
        $role->permissions()->detach($revoked);
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $definitions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();

        $this->confirmUpgrade(13)->expectsOutput('New permissions: academic.teacher_assignments.view, academic.teacher_assignments.manage')
            ->expectsOutput('Permission catalog version 13 was applied.')->assertSuccessful()->run();
        $this->assertDatabaseCount('permissions', count($definitions) + 2);
        $this->assertDatabaseCount('permission_role', count($grants) + 2);
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', self::TEACHER_ASSIGNMENTS_UPGRADE)->orderBy('key')->get()->all());
        $this->assertEquals($definitions, DB::table('permissions')->whereNotIn('name', self::TEACHER_ASSIGNMENTS_PERMISSIONS)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($definitions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));

        $other = User::factory()->create();
        $ids = [];
        foreach (self::TEACHER_ASSIGNMENTS_PERMISSIONS as $name) {
            $permission = Permission::query()->where('name', $name)->sole();
            $ids[$name] = $permission->id;
            $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }
        $marker = $this->marker(self::TEACHER_ASSIGNMENTS_UPGRADE);
        $this->assertSame('json', $marker->type);
        $this->assertSame('security', $marker->group);
        $this->assertTrue($marker->is_system);
        $this->assertFalse($marker->is_public);
        $record = json_decode($marker->value, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(12, $record['source_version']);
        $this->assertSame(13, $record['target_version']);
        $this->assertSame($ids, $record['permissions']);

        $writes = [];
        $this->recordWrites($writes);
        $this->upgradeCommand(['--to' => '13'])->expectsOutput('Permission catalog version 13 is already applied.')->assertSuccessful()->run();
        $this->assertSame([], $writes);
        $this->assertEquals($marker, $this->marker(self::TEACHER_ASSIGNMENTS_UPGRADE));
    }

    public function test_version_14_adds_only_timetable_grants_after_version_13_and_preserves_history(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        foreach (range(9, 12) as $version) {
            $this->recordUpgradeFixture($role, $version);
        }
        $key = 'security.rbac_upgrade.v14';
        $names = ['academic.timetables.view', 'academic.timetables.manage'];
        $this->upgradeCommand(['--to' => '14'])->expectsOutput('Permission catalog version 13 must be applied before version 14.')
            ->assertExitCode(Command::FAILURE)->run();
        $this->assertNull($this->marker($key));
        $this->assertFalse(DB::table('permissions')->whereIn('name', $names)->exists());

        $this->recordUpgradeFixture($role, 13);
        $revoked = Permission::query()->where('name', self::TEACHER_ASSIGNMENTS_PERMISSIONS[0])->sole();
        $role->permissions()->detach($revoked);
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $definitions = DB::table('permissions')->orderBy('id')->get()->all();
        $grants = DB::table('permission_role')->orderBy('permission_id')->get()->all();
        $this->confirmUpgrade(14)->expectsOutput('New permissions: academic.timetables.view, academic.timetables.manage')
            ->expectsOutput('Permission catalog version 14 was applied.')->assertSuccessful()->run();
        $this->assertDatabaseCount('permissions', count($definitions) + 2);
        $this->assertDatabaseCount('permission_role', count($grants) + 2);
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', $key)->orderBy('key')->get()->all());
        $this->assertEquals($definitions, DB::table('permissions')->whereNotIn('name', $names)->orderBy('id')->get()->all());
        $this->assertEquals($grants, DB::table('permission_role')->whereIn('permission_id', array_column($definitions, 'id'))->orderBy('permission_id')->get()->all());
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));
        $other = User::factory()->create();
        foreach ($names as $name) {
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($other)->denies('has-permission', $name));
        }
        $this->assertDatabaseHas('school_settings', ['key' => $key, 'type' => 'json', 'is_system' => true, 'is_public' => false]);
        $writes = [];
        $this->recordWrites($writes);
        $this->upgradeCommand(['--to' => '14'])->expectsOutput('Permission catalog version 14 is already applied.')->assertSuccessful()->run();
        $this->assertSame([], $writes);
    }

    public function test_version_15_grants_only_attendance_permissions_and_preserves_revocations(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        foreach (range(9, 14) as $version) {
            $this->recordUpgradeFixture($role, $version);
        }
        $revoked = Permission::query()->where('name', 'academic.timetables.view')->sole();
        $role->permissions()->detach($revoked);
        $previousGrants = $role->permissions()->orderBy('permissions.id')->pluck('permissions.id')->all();
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $key = 'security.rbac_upgrade.v15';
        $names = ['academic.attendance.view', 'academic.attendance.manage'];

        $this->confirmUpgrade(15)->expectsOutput('New permissions: academic.attendance.view, academic.attendance.manage')
            ->expectsOutput('Permission catalog version 15 was applied.')->assertSuccessful()->run();
        $newGrants = $role->permissions()->whereIn('name', $names)->pluck('permissions.id')->all();
        $this->assertCount(2, $newGrants);
        $this->assertEqualsCanonicalizing([...$previousGrants, ...$newGrants], $role->permissions()->pluck('permissions.id')->all());
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', $key)->orderBy('key')->get()->all());
        $this->assertDatabaseHas('school_settings', ['key' => $key, 'type' => 'json', 'is_system' => true, 'is_public' => false]);
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));
        foreach ($names as $name) {
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
        }
    }

    public function test_version_16_grants_only_assessment_permissions_and_preserves_revocations(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        foreach (range(9, 15) as $version) {
            $this->recordUpgradeFixture($role, $version);
        }
        $revoked = Permission::query()->where('name', 'academic.attendance.view')->sole();
        $role->permissions()->detach($revoked);
        $teacher = User::factory()->create();
        $teacher->roles()->attach(Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']));
        $previousGrants = DB::table('permission_role')->orderBy('role_id')->orderBy('permission_id')->get()->all();
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $key = 'security.rbac_upgrade.v16';
        $names = ['academic.assessments.view', 'academic.assessments.manage'];

        $this->confirmUpgrade(16)->expectsOutput('New permissions: academic.assessments.view, academic.assessments.manage')
            ->expectsOutput('Permission catalog version 16 was applied.')->assertSuccessful()->run();
        $new = Permission::query()->whereIn('name', $names)->pluck('id')->all();
        $this->assertCount(2, $new);
        $this->assertDatabaseCount('permission_role', count($previousGrants) + 2);
        $this->assertEquals($previousGrants, DB::table('permission_role')->whereNotIn('permission_id', $new)->orderBy('role_id')->orderBy('permission_id')->get()->all());
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', $key)->orderBy('key')->get()->all());
        $this->assertDatabaseHas('school_settings', ['key' => $key, 'type' => 'json', 'is_system' => true, 'is_public' => false]);
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));
        foreach ($names as $name) {
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($teacher)->denies('has-permission', $name));
        }

        $role->permissions()->detach(Permission::query()->where('name', $names[1])->sole());
        $this->upgradeCommand(['--to' => '16'])
            ->expectsOutput('Permission catalog version 16 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertFailed()->run();
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $names[1]));
    }

    public function test_version_17_grants_only_mark_permissions_and_preserves_revocations(): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        foreach (range(9, 16) as $version) {
            $this->recordUpgradeFixture($role, $version);
        }
        $revoked = Permission::query()->where('name', 'academic.assessments.manage')->sole();
        $role->permissions()->detach($revoked);
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $previousGrants = $role->permissions()->pluck('permissions.id')->all();
        $names = ['academic.marks.view', 'academic.marks.manage'];
        $key = 'security.rbac_upgrade.v17';
        $teacher = User::factory()->create();
        $teacher->roles()->attach(Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']));

        $this->confirmUpgrade(17)->expectsOutput('New permissions: academic.marks.view, academic.marks.manage')
            ->expectsOutput('Permission catalog version 17 was applied.')->assertSuccessful()->run();
        $new = Permission::query()->whereIn('name', $names)->pluck('id')->all();
        $this->assertCount(2, $new);
        $this->assertEqualsCanonicalizing([...$previousGrants, ...$new], $role->permissions()->pluck('permissions.id')->all());
        $this->assertDatabaseCount('permission_role', count($previousGrants) + 2);
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', $key)->orderBy('key')->get()->all());
        $this->assertDatabaseHas('school_settings', ['key' => $key, 'is_system' => true, 'is_public' => false]);
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));
        foreach ($names as $name) {
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($teacher)->denies('has-permission', $name));
        }

        $role->permissions()->detach(Permission::query()->where('name', $names[1])->sole());
        $this->upgradeCommand(['--to' => '17'])
            ->expectsOutput('Permission catalog version 17 was previously applied, but its grants have changed. Restoration requires separate authorization.')
            ->assertFailed()->run();
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $names[1]));
    }

    public function test_version_18_grants_only_user_and_role_administration_permissions_and_preserves_revocations(): void
    {
        $this->assertVersionGrantsOnlyItsPermissions(18, 'academic.marks.manage');
    }

    public function test_version_19_grants_only_calendar_lock_and_own_scope_permissions_and_preserves_revocations(): void
    {
        $this->assertVersionGrantsOnlyItsPermissions(19, 'admin.roles.manage');
    }

    public function test_version_20_grants_only_the_admissions_staff_rooms_holidays_and_promotion_permissions_and_preserves_revocations(): void
    {
        $this->assertVersionGrantsOnlyItsPermissions(20, 'academic.calendar.lock');
    }

    public function test_version_21_grants_only_the_attendance_grading_and_results_permissions_and_preserves_revocations(): void
    {
        $this->assertVersionGrantsOnlyItsPermissions(21, 'academic.holidays.manage');
    }

    public function test_version_22_grants_only_the_finance_permissions_and_preserves_revocations(): void
    {
        $this->assertVersionGrantsOnlyItsPermissions(22, 'academic.results.view');
    }

    public function test_version_23_grants_only_the_audit_permission_and_preserves_revocations(): void
    {
        $this->assertVersionGrantsOnlyItsPermissions(23, 'finance.fees.view');
    }

    public function test_version_24_grants_only_the_announcement_permissions_and_preserves_revocations(): void
    {
        $this->assertVersionGrantsOnlyItsPermissions(24, 'finance.fees.view');
    }

    public function test_version_25_grants_only_the_report_export_permissions_and_preserves_revocations(): void
    {
        $this->assertVersionGrantsOnlyItsPermissions(25, 'finance.fees.view');
    }

    private function assertVersionGrantsOnlyItsPermissions(int $version, string $revokedName): void
    {
        $administrator = $this->administratorWithVersion8History();
        $role = $administrator->roles()->sole();
        foreach (range(9, $version - 1) as $previous) {
            $this->recordUpgradeFixture($role, $previous);
        }
        $revoked = Permission::query()->where('name', $revokedName)->sole();
        $role->permissions()->detach($revoked);
        $history = DB::table('school_settings')->orderBy('key')->get()->all();
        $previousGrants = $role->permissions()->pluck('permissions.id')->all();
        $names = array_keys(config("school_rbac_upgrades.{$version}.permissions"));
        $key = 'security.rbac_upgrade.v'.$version;
        $teacher = User::factory()->create();
        $teacher->roles()->attach(Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']));

        $this->confirmUpgrade($version)->expectsOutput('New permissions: '.implode(', ', $names))
            ->expectsOutput("Permission catalog version {$version} was applied.")->assertSuccessful()->run();
        $new = Permission::query()->whereIn('name', $names)->pluck('id')->all();
        $this->assertCount(count($names), $new);
        $this->assertEqualsCanonicalizing([...$previousGrants, ...$new], $role->permissions()->pluck('permissions.id')->all());
        $this->assertDatabaseCount('permission_role', count($previousGrants) + count($names));
        $this->assertEquals($history, DB::table('school_settings')->where('key', '!=', $key)->orderBy('key')->get()->all());
        $this->assertDatabaseHas('school_settings', ['key' => $key, 'is_system' => true, 'is_public' => false]);
        $this->assertDatabaseHas('permissions', ['name' => $names[0], 'group' => config("school_rbac_upgrades.{$version}.group")]);
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $revoked->name));
        foreach ($names as $name) {
            $this->assertTrue(Gate::forUser($administrator)->allows('has-permission', $name));
            $this->assertTrue(Gate::forUser($teacher)->denies('has-permission', $name));
        }

        $removed = $names[1] ?? $names[0];
        $role->permissions()->detach(Permission::query()->where('name', $removed)->sole());
        $this->upgradeCommand(['--to' => (string) $version])
            ->expectsOutput("Permission catalog version {$version} was previously applied, but its grants have changed. Restoration requires separate authorization.")
            ->assertFailed()->run();
        $this->assertTrue(Gate::forUser($administrator)->denies('has-permission', $removed));
    }

    private function administratorWithVersion8History(): User
    {
        $administrator = $this->activatedAdministrator();
        $role = $administrator->roles()->sole();
        foreach (range(2, 8) as $version) {
            $this->recordUpgradeFixture($role, $version);
        }

        return $administrator;
    }

    private function assertUpgradeBlockedByConcurrentLock(int $version): void
    {
        $name = 'permission_upgrade_lock_test';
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
            $other->statement('LOCK TABLE public.permissions IN ROW EXCLUSIVE MODE NOWAIT');

            $this->confirmUpgrade($version)->expectsOutput('The permission upgrade tables are locked by another session.')
                ->assertExitCode(Command::FAILURE)->run();
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }
    }

    private function upgradedToVersion2(): User
    {
        $administrator = $this->activatedAdministrator();
        $this->confirmUpgrade()->assertSuccessful()->run();

        return $administrator;
    }

    private function upgradedToVersion3(): User
    {
        $administrator = $this->upgradedToVersion2();
        $this->confirmUpgrade(3)->assertSuccessful()->run();

        return $administrator;
    }

    private function upgradedToVersion4(): User
    {
        $administrator = $this->upgradedToVersion3();
        $this->confirmUpgrade(4)->assertSuccessful()->run();

        return $administrator;
    }

    private function upgradedToVersion5(): User
    {
        $administrator = $this->upgradedToVersion4();
        $this->confirmUpgrade(5)->assertSuccessful()->run();

        return $administrator;
    }

    private function upgradedToVersion6(): User
    {
        $administrator = $this->upgradedToVersion5();
        $this->confirmUpgrade(6)->assertSuccessful()->run();

        return $administrator;
    }

    private function upgradedToVersion7(): User
    {
        $administrator = $this->upgradedToVersion6();
        $this->confirmUpgrade(7)->assertSuccessful()->run();

        return $administrator;
    }

    private function recordUpgradeFixture(Role $role, int $version): void
    {
        $ids = [];
        foreach (config("school_rbac_upgrades.{$version}.permissions") as $name => $labels) {
            $permission = Permission::query()->forceCreate(['name' => $name, 'group' => config("school_rbac_upgrades.{$version}.group"), ...$labels]);
            $ids[$name] = $permission->id;
            $role->permissions()->attach($permission);
        }

        // Record the fixture without holding the upgrade command's table locks in the outer test transaction.
        DB::table('school_settings')->insert([
            'key' => 'security.rbac_upgrade.v'.$version, 'type' => 'json', 'group' => 'security', 'is_public' => false, 'is_system' => true,
            'value' => json_encode([
                'source_version' => $version - 1, 'target_version' => $version, 'role_id' => $role->id, 'role_name' => 'school_admin',
                'permissions' => $ids, 'applied_at' => sprintf('2026-01-01T00:00:%02d.000000Z', $version - 1),
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    private function activatedAdministrator(): User
    {
        $administrator = User::factory()->create(['email' => self::EMAIL]);
        $role = Role::query()->forceCreate([
            'name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true,
        ]);
        $administrator->roles()->attach($role);

        foreach (config('school_rbac.permissions') as $name => $labels) {
            $role->permissions()->attach(Permission::query()->forceCreate(['name' => $name, 'group' => 'school', ...$labels]));
        }

        DB::table('school_settings')->insert([
            'key' => self::ACTIVATION, 'type' => 'json', 'group' => 'security', 'is_public' => false, 'is_system' => true,
            'value' => json_encode([
                'catalog_version' => 1, 'administrator_user_id' => $administrator->id,
                'activated_at' => '2026-01-01T00:00:00.000000Z',
            ], JSON_THROW_ON_ERROR),
        ]);

        return $administrator;
    }

    private function upgradeCommand(array $options = []): PendingCommand
    {
        return $this->artisan('school:upgrade-permissions', array_replace([
            '--to' => '2', '--connection' => 'pgsql', '--expected-database' => DatabaseSafetyGuard::EXPECTED_DATABASE,
        ], $options));
    }

    private function confirmUpgrade(int $version = 2): PendingCommand
    {
        return $this->upgradeCommand(['--to' => (string) $version])->expectsQuestion('Confirm the existing administrator email', self::EMAIL)
            ->expectsConfirmation(match ($version) {
                2 => self::CONFIRM,
                3 => self::CONFIRM_TERMS,
                4 => self::CONFIRM_STAGES,
                5 => self::CONFIRM_GRADES,
                6 => self::CONFIRM_SECTIONS,
                7 => self::CONFIRM_STUDENTS,
                8 => self::CONFIRM_ENROLLMENTS,
                9 => self::CONFIRM_GUARDIANS,
                10 => self::CONFIRM_TEACHERS,
                11 => self::CONFIRM_SUBJECTS,
                12 => self::CONFIRM_CURRICULUM,
                13 => self::CONFIRM_TEACHER_ASSIGNMENTS,
                14 => 'Apply permission catalog version 14 in school_platform_test?',
                15 => 'Apply permission catalog version 15 in school_platform_test?',
                16 => 'Apply permission catalog version 16 in school_platform_test?',
                17 => 'Apply permission catalog version 17 in school_platform_test?',
                18 => 'Apply permission catalog version 18 in school_platform_test?',
                19 => 'Apply permission catalog version 19 in school_platform_test?',
                20 => 'Apply permission catalog version 20 in school_platform_test?',
                21 => 'Apply permission catalog version 21 in school_platform_test?',
                22 => 'Apply permission catalog version 22 in school_platform_test?',
                23 => 'Apply permission catalog version 23 in school_platform_test?',
                24 => 'Apply permission catalog version 24 in school_platform_test?',
                25 => 'Apply permission catalog version 25 in school_platform_test?',
            }, 'yes');
    }

    private function marker(string $key): ?object
    {
        return DB::table('school_settings')->where('key', $key)->first();
    }

    private function version2Names(): array
    {
        return DB::table('permissions')->whereIn('name', self::NAMES)->orderBy('name')->pluck('name')->all();
    }

    private function assertNoUpgrade(): void
    {
        $this->assertSame([], $this->version2Names());
        $this->assertNull($this->marker(self::UPGRADE));
    }

    private function assertNoTermsUpgrade(): void
    {
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::TERMS_PERMISSIONS)->exists());
        $this->assertNull($this->marker(self::TERMS_UPGRADE));
    }

    private function assertNoStagesUpgrade(): void
    {
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::STAGES_PERMISSIONS)->exists());
        $this->assertNull($this->marker(self::STAGES_UPGRADE));
    }

    private function assertNoGradesUpgrade(): void
    {
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::GRADES_PERMISSIONS)->exists());
        $this->assertNull($this->marker(self::GRADES_UPGRADE));
    }

    private function assertNoSectionsUpgrade(): void
    {
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::SECTIONS_PERMISSIONS)->exists());
        $this->assertNull($this->marker(self::SECTIONS_UPGRADE));
    }

    private function assertNoStudentsUpgrade(): void
    {
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::STUDENTS_PERMISSIONS)->exists());
        $this->assertNull($this->marker(self::STUDENTS_UPGRADE));
    }

    private function assertNoEnrollmentsUpgrade(): void
    {
        $this->assertFalse(DB::table('permissions')->whereIn('name', self::ENROLLMENTS_PERMISSIONS)->exists());
        $this->assertNull($this->marker(self::ENROLLMENTS_UPGRADE));
    }

    private function version3History(): array
    {
        return [$this->marker(self::ACTIVATION), $this->marker(self::UPGRADE), $this->marker(self::TERMS_UPGRADE)];
    }

    private function version4History(): array
    {
        return [...$this->version3History(), $this->marker(self::STAGES_UPGRADE)];
    }

    private function version5History(): array
    {
        return [...$this->version4History(), $this->marker(self::GRADES_UPGRADE)];
    }

    private function version6History(): array
    {
        return [...$this->version5History(), $this->marker(self::SECTIONS_UPGRADE)];
    }

    private function version7History(): array
    {
        return [...$this->version6History(), $this->marker(self::STUDENTS_UPGRADE)];
    }

    private function recordWrites(array &$writes): void
    {
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (preg_match('/\A\s*(?:insert|update|delete|truncate)\b/i', $sql)) {
                $writes[] = $sql;
            }
        });
    }
}
