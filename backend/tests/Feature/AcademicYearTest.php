<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Tests\Support\DatabaseSafetyGuard;
use Tests\TestCase;

class AcademicYearTest extends TestCase
{
    use DatabaseTransactions;

    private const URI = '/api/academic/years';

    private const VIEW = 'academic.years.view';

    private const MANAGE = 'academic.years.manage';

    private const PASSWORD = 'academic-year-fixture-password';

    private const DATES = ['start_date' => '2026-09-01', 'end_date' => '2027-06-30'];

    // Years created through the API use a range that never overlaps the fixtures made by createYear().
    private const NEW_DATES = ['start_date' => '2040-09-01', 'end_date' => '2041-06-30'];

    private int $fixtureYears = 0;

    public function test_guest_requests_return_json_unauthorized_for_all_endpoints(): void
    {
        $this->enforceCsrf();
        $unauthenticated = ['message' => 'Unauthenticated.'];

        $this->get(self::URI)->assertUnauthorized()->assertExactJson($unauthenticated);
        $this->get(self::URI.'/1')->assertUnauthorized()->assertExactJson($unauthenticated);
        $this->postJson(self::URI, $this->payload())->assertUnauthorized()->assertExactJson($unauthenticated);
        $this->patchJson(self::URI.'/1', ['name' => 'Rejected'])->assertUnauthorized()->assertExactJson($unauthenticated);
        $this->put(self::URI.'/1/current')->assertUnauthorized()->assertExactJson($unauthenticated);
        $this->assertDatabaseCount('academic_years', 0);
    }

    public function test_the_school_admin_role_alone_does_not_grant_access_or_reveal_missing_years(): void
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]);
        $user->roles()->attach($role);
        $this->actingAs($user, 'web');

        $this->get(self::URI)->assertForbidden()->assertJsonStructure(['message']);
        $this->get(self::URI.'/1')->assertForbidden()->assertJsonStructure(['message']);
        $this->postJson(self::URI, $this->payload())->assertForbidden();
        $this->patchJson(self::URI.'/1', ['name' => 'Rejected'])->assertForbidden();
        $this->put(self::URI.'/1/current')->assertForbidden();
        $this->assertDatabaseCount('academic_years', 0);
    }

    public function test_view_and_manage_permissions_are_independent(): void
    {
        $id = $this->createYear('Year with permissions');
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson(self::URI)->assertOk();
        $this->getJson(self::URI.'/'.$id)->assertOk();
        $this->postJson(self::URI, $this->payload())->assertForbidden();
        $this->patchJson(self::URI.'/'.$id, ['name' => 'Rejected'])->assertForbidden();
        $this->put(self::URI.'/'.$id.'/current')->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->getJson(self::URI)->assertForbidden();
        $this->getJson(self::URI.'/'.$id)->assertForbidden();
        $this->patchJson(self::URI.'/'.$id, ['name' => 'Accepted'])->assertOk();
    }

    public function test_the_empty_year_list_returns_an_empty_data_array(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web')->get(self::URI)
            ->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
    }

    public function test_list_orders_by_start_date_descending_and_detail_exposes_only_the_contract_fields(): void
    {
        $old = $this->createYear('Earlier start', ['start_date' => '2025-09-01', 'end_date' => '2026-06-30']);
        $first = $this->createYear('Middle start', self::DATES);
        $last = $this->createYear('Latest start', ['start_date' => '2027-09-01', 'end_date' => '2028-06-30', 'is_locked' => true, 'is_current' => true]);
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');

        $this->getJson(self::URI)->assertOk()->assertJsonPath('data.*.id', [$last, $first, $old]);
        $this->get(self::URI.'/'.$last)->assertOk()->assertExactJson(['data' => [
            'id' => $last, 'name' => 'Latest start', 'start_date' => '2027-09-01', 'end_date' => '2028-06-30', 'is_current' => true, 'is_locked' => true,
        ]]);
    }

    public function test_authorized_requests_for_a_missing_year_return_json_not_found(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');

        $this->get(self::URI.'/1')->assertNotFound()->assertJsonPath('message', 'The academic year was not found.');
        $this->getJson(self::URI.'/9223372036854775808')->assertNotFound();
        $this->patchJson(self::URI.'/1', ['name' => 'Missing'])->assertNotFound();
        $this->put(self::URI.'/1/current')->assertNotFound()->assertJsonPath('message', 'The academic year was not found.');
    }

    public function test_creation_trims_the_name_and_does_not_create_related_records(): void
    {
        $this->createYear('Existing earlier year');
        DB::table('school_settings')->insert(['key' => 'academic.terms_count', 'value' => '3', 'type' => 'integer', 'group' => 'academic']);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $created = $this->postJson(self::URI, $this->payload(['name' => '  Academic year  ']))->assertCreated();
        $id = $created->json('data.id');
        $this->assertIsInt($id);
        $created->assertExactJson(['data' => [
            'id' => $id, 'name' => 'Academic year', ...self::NEW_DATES, 'is_current' => false, 'is_locked' => false,
        ]]);
        $this->assertDatabaseHas('academic_years', ['id' => $id, 'name' => 'Academic year', ...self::NEW_DATES, 'is_current' => false, 'is_locked' => false]);
        $this->assertDatabaseCount('academic_years', 2);
        foreach (['academic_terms', 'class_sections', 'curriculum_subjects'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_creation_and_date_changes_reject_years_that_overlap_another_year(): void
    {
        $existing = $this->createYear('Existing year', self::DATES);
        $other = $this->createYear('Other year', self::NEW_DATES);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $conflict = ['message' => 'The academic year dates overlap another academic year.'];

        $this->postJson(self::URI, $this->payload(['name' => 'Overlap', 'start_date' => '2027-06-30', 'end_date' => '2027-12-01']))
            ->assertConflict()->assertExactJson($conflict);
        $this->patchJson(self::URI.'/'.$other, ['start_date' => '2027-01-01', 'end_date' => '2041-06-30'])
            ->assertConflict()->assertExactJson($conflict);
        $this->postJson(self::URI, $this->payload(['name' => 'Adjacent', 'start_date' => '2027-07-01', 'end_date' => '2027-12-01']))
            ->assertCreated();
        $this->assertDatabaseHas('academic_years', ['id' => $existing, 'end_date' => '2027-06-30']);
    }

    public function test_creation_requires_a_valid_name_and_strict_increasing_calendar_dates(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->postJson(self::URI, ['name' => 'Missing dates'])
            ->assertUnprocessable()->assertJsonValidationErrors(['start_date', 'end_date']);

        foreach ([
            ['name', '   '], ['name', str_repeat('a', 101)], ['name', "bad\0name"],
            ['start_date', '2026-9-01'], ['start_date', '2026-02-29'], ['start_date', '0000-01-01'],
            ['start_date', ' 2026-09-01'], ['start_date', 20260901], ['end_date', '2027-06-30T00:00:00Z'],
            ['end_date', '2026-09-01'], ['end_date', '2026-08-31'],
        ] as [$field, $value]) {
            $this->postJson(self::URI, $this->payload([$field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseCount('academic_years', 0);
    }

    public function test_write_payloads_reject_unknown_and_system_fields_without_any_change(): void
    {
        $id = $this->createYear('Original');
        $before = $this->yearRow($id);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach ([
            'id' => 8, 'is_current' => true, 'is_locked' => true, 'created_at' => '2026-01-01',
            'updated_at' => '2026-01-01', 'tenant_id' => 2, 'unexpected' => 'rejected',
        ] as $field => $value) {
            $this->postJson(self::URI, $this->payload([$field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors('payload');
            $this->patchJson(self::URI.'/'.$id, ['name' => 'Rejected', $field => $value])
                ->assertUnprocessable()->assertJsonValidationErrors('payload');
        }

        $this->assertEquals($before, $this->yearRow($id));
        $this->assertDatabaseCount('academic_years', 1);
    }

    public function test_writes_require_supported_json_and_patch_requires_a_field(): void
    {
        $id = $this->createYear('Original');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->post(self::URI, $this->payload())->assertStatus(415)->assertJsonStructure(['message']);
        $this->patch(self::URI.'/'.$id, ['name' => 'Form'])->assertStatus(415)->assertJsonStructure(['message']);
        $this->call('PATCH', self::URI.'/'.$id, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->call('POST', self::URI, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"name":')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson(self::URI.'/'.$id.'?is_locked=1', ['name' => 'Rejected'])
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertSame('Original', $this->yearRow($id)->name);
    }

    public function test_database_name_uniqueness_returns_controlled_conflicts_for_creation_and_update(): void
    {
        $this->createYear('Taken name');
        $id = $this->createYear('Other year');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $error = ['message' => 'An academic year with that name already exists.'];

        $this->postJson(self::URI, $this->payload(['name' => ' Taken name ']))->assertConflict()->assertExactJson($error);
        $this->patchJson(self::URI.'/'.$id, ['name' => 'Taken name'])->assertConflict()->assertExactJson($error);
        $this->assertSame('Other year', $this->yearRow($id)->name);
        $this->assertDatabaseCount('academic_years', 2);
    }

    public function test_partial_updates_preserve_omitted_fields_and_validate_the_merged_range(): void
    {
        $id = $this->createYear('Original name');
        $before = $this->yearRow($id);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson(self::URI.'/'.$id, ['start_date' => '2027-06-30'])
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->assertEquals($before, $this->yearRow($id));
        $this->patchJson(self::URI.'/'.$id, ['end_date' => '2027-07-10'])->assertOk()->assertExactJson(['data' => [
            'id' => $id, 'name' => 'Original name', 'start_date' => self::DATES['start_date'], 'end_date' => '2027-07-10',
            'is_current' => false, 'is_locked' => false,
        ]]);
    }

    public function test_identical_update_does_not_change_updated_at(): void
    {
        $id = $this->createYear('Same year');
        $before = $this->yearRow($id);

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web')
            ->patchJson(self::URI.'/'.$id, $this->payload(['name' => '  Same year  ', ...self::DATES]))->assertOk();

        $this->assertEquals($before, $this->yearRow($id));
    }

    public function test_locked_years_cannot_be_edited(): void
    {
        $id = $this->createYear('Locked year', ['is_locked' => true]);
        $before = $this->yearRow($id);

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web')
            ->patchJson(self::URI.'/'.$id, ['name' => 'Rejected', 'end_date' => '2027-07-01'])
            ->assertConflict()->assertJsonPath('message', 'The academic year is locked.');

        $this->assertEquals($before, $this->yearRow($id));
    }

    public function test_each_direct_dependency_blocks_date_changes_but_allows_renaming_with_an_unchanged_date(): void
    {
        $termYear = $this->createYear('Year with a term');
        DB::table('academic_terms')->insert([
            'academic_year_id' => $termYear, 'name_ar' => 'الفصل الأول', 'term_order' => 1,
            'start_date' => '2026-09-01', 'end_date' => '2026-12-20',
        ]);
        $stage = DB::table('educational_stages')->insertGetId(['code' => 'stage', 'name_ar' => 'مرحلة', 'display_order' => 1]);
        $grade = DB::table('grade_levels')->insertGetId(['educational_stage_id' => $stage, 'code' => 'grade', 'name_ar' => 'صف', 'level_order' => 1]);
        $sectionYear = $this->createYear('Year with a section');
        DB::table('class_sections')->insert(['academic_year_id' => $sectionYear, 'grade_level_id' => $grade, 'section_code' => 'A', 'name_ar' => 'شعبة']);
        $subject = DB::table('subjects')->insertGetId(['code' => 'subject', 'name_ar' => 'مادة']);
        $curriculumYear = $this->createYear('Year with curriculum');
        DB::table('curriculum_subjects')->insert(['academic_year_id' => $curriculumYear, 'grade_level_id' => $grade, 'subject_id' => $subject]);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach ([$termYear, $sectionYear, $curriculumYear] as $id) {
            $before = $this->yearRow($id);
            $this->patchJson(self::URI.'/'.$id, ['name' => 'Rejected', 'end_date' => substr($before->end_date, 0, 8).'20'])
                ->assertConflict()->assertJsonPath('message', 'The academic year dates cannot change while related records exist.');
            $this->assertEquals($before, $this->yearRow($id));
            $this->patchJson(self::URI.'/'.$id, ['name' => 'Renamed '.$id, 'end_date' => $before->end_date])
                ->assertOk()->assertJsonPath('data.name', 'Renamed '.$id)->assertJsonPath('data.end_date', $before->end_date);
        }
    }

    public function test_current_selection_can_initialize_switch_and_repeat_without_a_write(): void
    {
        $first = $this->createYear('First selection');
        $second = $this->createYear('Second selection');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->put(self::URI.'/'.$first.'/current')->assertOk()->assertJsonPath('data.is_current', true);
        $this->assertTrue($this->yearRow($first)->is_current);
        $this->put(self::URI.'/'.$second.'/current')->assertOk()->assertJsonPath('data.is_current', true);
        $this->assertFalse($this->yearRow($first)->is_current);
        $this->assertSame([$second], DB::table('academic_years')->where('is_current', true)->pluck('id')->all());

        $before = DB::table('academic_years')->orderBy('id')->get()->all();
        $writes = [];
        DB::connection()->beforeExecuting(function (string $sql) use (&$writes): void {
            if (str_starts_with($sql, 'update "public"."academic_years"')) {
                $writes[] = $sql;
            }
        });

        $this->put(self::URI.'/'.$second.'/current')->assertOk()->assertJsonPath('data.is_current', true);
        $this->assertSame([], $writes);
        $this->assertEquals($before, DB::table('academic_years')->orderBy('id')->get()->all());
    }

    public function test_current_selection_rejects_a_new_locked_target_but_can_leave_a_locked_current_year(): void
    {
        $previous = $this->createYear('Locked current', ['is_current' => true, 'is_locked' => true]);
        $locked = $this->createYear('Locked target', ['is_locked' => true]);
        $target = $this->createYear('New current');
        $before = $this->yearRow($previous);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->put(self::URI.'/'.$locked.'/current')->assertConflict()->assertJsonPath('message', 'A locked academic year cannot be selected as current.');
        $this->put(self::URI.'/'.$previous.'/current')->assertOk()->assertJsonPath('data.is_locked', true);
        $this->assertEquals($before, $this->yearRow($previous));

        $this->put(self::URI.'/'.$target.'/current')->assertOk()->assertJsonPath('data.is_current', true);
        $after = $this->yearRow($previous);
        $this->assertFalse($after->is_current);
        $before->is_current = false;
        $before->updated_at = $after->updated_at;
        $this->assertEquals($before, $after);
        $this->assertFalse($this->yearRow($locked)->is_current);
    }

    public function test_current_selection_rejects_a_body_or_query_input(): void
    {
        $id = $this->createYear('Not selected');
        $uri = self::URI.'/'.$id.'/current';
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->putJson($uri, ['is_current' => true])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->call('PUT', $uri, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->put($uri, ['is_current' => true])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->put($uri.'?is_current=1')->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertFalse($this->yearRow($id)->is_current);
    }

    public function test_switching_current_rolls_back_the_first_write_when_the_second_fails(): void
    {
        $first = $this->createYear('Previous current', ['is_current' => true]);
        $second = $this->createYear('Target');
        $before = DB::table('academic_years')->orderBy('id')->get()->all();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        config(['app.debug' => true]);
        Exceptions::fake();

        $currentDuringSwitch = null;
        DB::connection()->beforeExecuting(function (string $sql) use (&$currentDuringSwitch): void {
            if (str_starts_with($sql, 'update "public"."academic_years"') && str_contains($sql, 'where "id" = ?')) {
                $currentDuringSwitch = DB::table('academic_years')->where('is_current', true)->count();
                DB::select('SELECT 1 / 0');
            }
        });

        $this->put(self::URI.'/'.$second.'/current')->assertStatus(500)
            ->assertExactJson(['message' => 'The academic years are temporarily unavailable.']);

        Exceptions::assertReported(fn (QueryException $exception): bool => $exception->getCode() === '22012');
        $this->assertSame(0, $currentDuringSwitch);
        $this->assertTrue($this->yearRow($first)->is_current);
        $this->assertEquals($before, DB::table('academic_years')->orderBy('id')->get()->all());
    }

    public function test_real_postgresql_lock_contention_returns_conflict_without_changing_current_year(): void
    {
        $first = $this->createYear('Previous current', ['is_current' => true]);
        $second = $this->createYear('Blocked target');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $name = 'academic_year_contention';
        $config = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($config);
        config(["database.connections.{$name}" => $config, 'app.debug' => true]);
        Exceptions::fake();
        $other = DB::connection($name);

        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $name);
            $identity = $other->selectOne('SELECT host(inet_server_addr()) AS host, current_schema() AS schema_name');
            $this->assertSame(DatabaseSafetyGuard::EXPECTED_HOST, $identity->host);
            $this->assertSame('public', $identity->schema_name);
            $other->beginTransaction();
            $other->statement('LOCK TABLE public.academic_years IN ROW EXCLUSIVE MODE NOWAIT');

            $this->put(self::URI.'/'.$second.'/current')->assertConflict()
                ->assertExactJson(['message' => 'The academic year conflicts with another change.']);
            Exceptions::assertReported(fn (QueryException $exception): bool => $exception->getCode() === '55P03'
                && $exception->getSql() === 'LOCK TABLE public.academic_years IN EXCLUSIVE MODE NOWAIT');
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertSame([$first], DB::table('academic_years')->where('is_current', true)->pluck('id')->all());
        $this->assertFalse($this->yearRow($second)->is_current);
    }

    public function test_session_writes_require_csrf_for_all_mutating_routes(): void
    {
        $id = $this->createYear('Existing year');
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $sessionId);

        $this->postJson(self::URI, $this->payload())->assertStatus(419);
        $this->patchJson(self::URI.'/'.$id, ['name' => 'Blocked'])->assertStatus(419);
        $this->put(self::URI.'/'.$id.'/current')->assertStatus(419)->assertJsonPath('message', 'CSRF token mismatch.');
        $this->assertDatabaseCount('academic_years', 1);
        $this->assertFalse($this->yearRow($id)->is_current);

        $session->flush();
        Auth::forgetGuards();
        $headers = ['X-CSRF-TOKEN' => $token];
        $this->postJson(self::URI, $this->payload(), $headers)->assertCreated();
        $this->patchJson(self::URI.'/'.$id, ['name' => 'Renamed'], $headers)->assertOk();
        $this->put(self::URI.'/'.$id.'/current', [], $headers)->assertOk()->assertJsonPath('data.is_current', true);
    }

    public function test_year_writes_leave_school_settings_profile_and_rbac_records_unchanged(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'Unchanged school']);
        DB::table('school_settings')->insert(['key' => 'academic.terms_count', 'value' => '2', 'type' => 'integer', 'group' => 'academic']);
        $tables = ['school_profile', 'school_settings', 'users', 'roles', 'permissions', 'role_user', 'permission_role'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->get()->all();
        }

        $created = $this->postJson(self::URI, $this->payload())->assertCreated();
        $id = $created->json('data.id');
        $this->patchJson(self::URI.'/'.$id, ['name' => 'Updated year'])->assertOk();
        $this->put(self::URI.'/'.$id.'/current')->assertOk();

        foreach ($tables as $table) {
            $this->assertEqualsCanonicalizing($before[$table], DB::table($table)->get()->all());
        }
        $this->assertDatabaseCount('academic_terms', 0);
    }

    private function createYear(string $name, array $attributes = []): int
    {
        // The first fixture year uses DATES. Each later one moves forward a year so calendars never overlap.
        $shift = $this->fixtureYears++;

        return DB::table('academic_years')->insertGetId([
            'name' => $name, 'start_date' => (2026 + $shift).'-09-01', 'end_date' => (2027 + $shift).'-06-30',
            'updated_at' => '2025-01-01 00:00:00+00', ...$attributes,
        ]);
    }

    private function yearRow(int $id): object
    {
        return DB::table('academic_years')->where('id', $id)->first();
    }

    private function payload(array $attributes = []): array
    {
        return ['name' => 'New academic year', ...self::NEW_DATES, ...$attributes];
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'academic-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
        $user->roles()->attach($role);

        foreach ($permissions as $name) {
            $permission = Permission::query()->forceCreate([
                'name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار',
            ]);
            $role->permissions()->attach($permission);
        }

        return $user;
    }

    private function enforceCsrf(): void
    {
        $this->app->instance(
            PreventRequestForgery::class,
            new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
            {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            },
        );
    }
}
