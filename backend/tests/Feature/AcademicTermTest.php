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

class AcademicTermTest extends TestCase
{
    use DatabaseTransactions;

    private const VIEW = 'academic.terms.view';

    private const MANAGE = 'academic.terms.manage';

    private const PASSWORD = 'academic-term-fixture-password';

    private const DATES = ['start_date' => '2026-09-01', 'end_date' => '2026-12-20'];

    private int $fixtureYears = 0;

    public function test_guest_requests_return_json_unauthorized_for_all_routes(): void
    {
        $this->enforceCsrf();
        $path = $this->termsUri(1);
        $error = ['message' => 'Unauthenticated.'];

        $this->get($path)->assertUnauthorized()->assertExactJson($error);
        $this->get($path.'/1')->assertUnauthorized();
        $this->postJson($path, $this->payload())->assertUnauthorized();
        $this->patchJson($path.'/1', ['name_ar' => 'مرفوض'])->assertUnauthorized();
        $this->put($path.'/1/current')->assertUnauthorized()->assertExactJson($error);
        $this->assertDatabaseCount('academic_terms', 0);
    }

    public function test_school_admin_without_grants_cannot_read_or_write_terms(): void
    {
        $role = Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]);
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $this->actingAs($user, 'web');
        $path = $this->termsUri(1);

        $this->get($path)->assertForbidden()->assertJsonStructure(['message']);
        $this->get($path.'/1')->assertForbidden();
        $this->postJson($path, $this->payload())->assertForbidden();
        $this->patchJson($path.'/1', ['name_ar' => 'مرفوض'])->assertForbidden();
        $this->put($path.'/1/current')->assertForbidden();
        $this->assertDatabaseCount('academic_terms', 0);
    }

    public function test_view_and_manage_permissions_are_independent(): void
    {
        $year = $this->createYear('Year');
        $term = $this->createTerm($year, 1);
        $path = $this->termsUri($year);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson($path)->assertOk();
        $this->getJson($path.'/'.$term)->assertOk();
        $this->postJson($path, $this->payload(['term_order' => 2]))->assertForbidden();
        $this->patchJson($path.'/'.$term, ['name_ar' => 'مرفوض'])->assertForbidden();
        $this->put($path.'/'.$term.'/current')->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->getJson($path)->assertForbidden();
        $this->getJson($path.'/'.$term)->assertForbidden();
        $this->patchJson($path.'/'.$term, ['name_ar' => 'اسم جديد'])->assertOk();
    }

    public function test_an_existing_year_without_terms_returns_an_empty_list(): void
    {
        $year = $this->createYear('Empty year', ['is_locked' => true]);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web')->get($this->termsUri($year))
            ->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
    }

    public function test_list_is_scoped_and_ordered_and_detail_returns_only_contract_fields(): void
    {
        $year = $this->createYear('Listed year');
        $other = $this->createYear('Other year');
        $second = $this->createTerm($year, 2);
        $first = $this->createTerm($year, 1, ['name_en' => 'First term', 'is_current' => true, 'is_locked' => true]);
        $this->createTerm($other, 1);
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');

        $this->getJson($this->termsUri($year))->assertOk()->assertJsonPath('data.*.id', [$first, $second]);
        $this->get($this->termsUri($year).'/'.$first)->assertOk()->assertExactJson(['data' => [
            'id' => $first, 'academic_year_id' => $year, 'name_ar' => 'الفصل 1', 'name_en' => 'First term',
            'term_order' => 1, ...self::DATES, 'is_current' => true, 'is_locked' => true,
        ]]);
    }

    public function test_missing_years_and_cross_year_term_ids_return_404_without_changing_the_term(): void
    {
        $year = $this->createYear('Requested year');
        $other = $this->createYear('Other year');
        $term = $this->createTerm($other, 1);
        $original = $this->termRow($term);
        $missing = $this->termsUri(PHP_INT_MAX);
        $wrong = $this->termsUri($year).'/'.$term;
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');

        $this->get($missing)->assertNotFound()->assertJsonPath('message', 'The academic year was not found.');
        $this->postJson($missing, $this->payload())->assertNotFound();
        $this->get($wrong)->assertNotFound()->assertJsonPath('message', 'The academic term was not found in this year.');
        $this->patchJson($wrong, ['name_ar' => 'مرفوض'])->assertNotFound();
        $this->put($wrong.'/current')->assertNotFound();
        $this->get($this->termsUri($year).'/9223372036854775808')->assertNotFound();
        $this->assertEquals($original, $this->termRow($term));
    }

    public function test_creation_uses_the_route_year_and_stops_at_the_configured_term_count_without_creating_related_records(): void
    {
        $year = $this->createYear('Year');
        DB::table('school_settings')->insert(['key' => 'academic.terms_count', 'value' => '1', 'type' => 'integer', 'group' => 'academic']);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $path = $this->termsUri($year);

        $created = $this->postJson($path, $this->payload(['name_ar' => '  الفصل الأول  ']))->assertCreated();
        $id = $created->json('data.id');
        $this->assertIsInt($id);
        $created->assertExactJson(['data' => [
            'id' => $id, 'academic_year_id' => $year, 'name_ar' => 'الفصل الأول', 'name_en' => null,
            'term_order' => 1, ...self::DATES, 'is_current' => false, 'is_locked' => false,
        ]]);
        $second = $this->payload(['term_order' => 32767, 'name_en' => ' Second term ', 'start_date' => '2027-01-05', 'end_date' => '2027-03-20']);
        $this->postJson($path, $second)->assertConflict()
            ->assertJsonPath('message', 'The academic year already has the configured number of terms.');
        $this->assertDatabaseCount('academic_terms', 1);
        DB::table('school_settings')->where('key', 'academic.terms_count')->update(['value' => '2']);
        $this->postJson($path, $second)
            ->assertCreated()->assertJsonPath('data.term_order', 32767)->assertJsonPath('data.name_en', 'Second term');
        $this->assertDatabaseCount('academic_terms', 2);
        foreach (['class_sections', 'curriculum_subjects', 'teacher_class_assignments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_names_and_order_are_validated_without_coercing_json_numbers(): void
    {
        $path = $this->termsUri($this->createYear('Year'));
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->postJson($path, ['term_order' => 1, ...self::DATES])->assertUnprocessable()->assertJsonValidationErrors('name_ar');
        foreach ([
            ['name_ar', '   '], ['name_ar', str_repeat('a', 101)], ['name_ar', null], ['name_en', str_repeat('a', 101)],
            ['name_en', 1], ['term_order', 0], ['term_order', -1], ['term_order', 32768],
            ['term_order', '1'], ['term_order', 1.0], ['term_order', 1.5], ['term_order', true], ['term_order', null],
        ] as [$field, $value]) {
            $json = json_encode($this->payload([$field => $value]), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
            $this->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json'], $json)
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('academic_terms', 0);
    }

    public function test_date_validation_is_strict_and_parent_boundaries_are_inclusive(): void
    {
        $path = $this->termsUri($this->createYear('Year'));
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach ([
            ['start_date', '2026-9-01'], ['start_date', ' 2026-09-01'], ['start_date', '2026-02-29'],
            ['start_date', '0000-01-01'], ['start_date', '2026-08-31'], ['end_date', '2026-09-01'],
            ['end_date', '2026-08-31'], ['end_date', '2027-07-01'], ['end_date', '2026-12-20T00:00:00Z'],
        ] as [$field, $value]) {
            $this->postJson($path, $this->payload([$field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('academic_terms', 0);
        $this->postJson($path, $this->payload(['end_date' => '2027-06-30']))
            ->assertCreated()->assertJsonPath('data.start_date', '2026-09-01')->assertJsonPath('data.end_date', '2027-06-30');
    }

    public function test_order_uniqueness_is_scoped_to_a_year_and_conflicts_leave_the_transaction_usable(): void
    {
        $year = $this->createYear('First year');
        $other = $this->createYear('Second year');
        $this->createTerm($year, 1);
        $term = $this->createTerm($year, 2);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $path = $this->termsUri($year);
        $conflict = ['message' => 'An academic term with that order already exists in this year.'];

        $this->postJson($path, $this->payload())->assertConflict()->assertExactJson($conflict);
        $this->patchJson($path.'/'.$term, ['term_order' => 1])->assertConflict()->assertExactJson($conflict);
        $this->assertSame(2, $this->termRow($term)->term_order);
        $this->postJson($this->termsUri($other), $this->payload(['start_date' => '2027-09-01', 'end_date' => '2027-12-20']))
            ->assertCreated()->assertJsonPath('data.term_order', 1);
        $this->assertDatabaseCount('academic_terms', 3);
    }

    public function test_terms_of_one_year_cannot_overlap_but_other_years_and_adjacent_dates_are_allowed(): void
    {
        $year = $this->createYear('Year');
        $first = $this->createTerm($year, 1);
        $second = $this->createTerm($year, 2);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $path = $this->termsUri($year);
        $conflict = ['message' => 'The academic term dates overlap another term in this year.'];

        $this->postJson($path, $this->payload(['term_order' => 3, 'start_date' => '2026-12-20', 'end_date' => '2027-01-10']))
            ->assertConflict()->assertExactJson($conflict);
        $this->patchJson($path.'/'.$second, ['start_date' => '2026-12-01'])->assertConflict()->assertExactJson($conflict);
        $this->postJson($path, $this->payload(['term_order' => 3, 'start_date' => '2026-12-21', 'end_date' => '2027-01-04']))
            ->assertCreated();
        $this->assertDatabaseCount('academic_terms', 3);
        $this->assertSame('2026-12-20', $this->termRow($first)->end_date);
    }

    public function test_unknown_and_system_managed_fields_cannot_be_written(): void
    {
        $year = $this->createYear('Year');
        $term = $this->createTerm($year, 1);
        $original = $this->termRow($term);
        $path = $this->termsUri($year);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach (['id', 'academic_year_id', 'is_current', 'is_locked', 'created_at', 'updated_at', 'unexpected'] as $field) {
            $this->postJson($path, $this->payload([$field => 1]))->assertUnprocessable()->assertJsonValidationErrors('payload');
            $this->patchJson($path.'/'.$term, ['name_ar' => 'مرفوض', $field => 1])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->assertEquals($original, $this->termRow($term));
        $this->assertDatabaseCount('academic_terms', 1);
    }

    public function test_writes_reject_malformed_or_empty_json_and_unsupported_media_types(): void
    {
        $year = $this->createYear('Year');
        $term = $this->createTerm($year, 1);
        $path = $this->termsUri($year);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->post($path, $this->payload())->assertStatus(415)->assertJsonStructure(['message']);
        $this->patch($path.'/'.$term, ['name_ar' => 'مرفوض'])->assertStatus(415);
        $this->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"name_ar":')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->call('PATCH', $path.'/'.$term, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson($path.'/'.$term.'?term_order=2', ['name_ar' => 'مرفوض'])
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
    }

    public function test_patch_merges_the_date_range_preserves_omitted_fields_and_can_clear_the_english_name(): void
    {
        $year = $this->createYear('Year');
        $term = $this->createTerm($year, 1, ['name_en' => 'Original']);
        $before = $this->termRow($term);
        $path = $this->termsUri($year).'/'.$term;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($path, ['start_date' => self::DATES['end_date']])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->patchJson($path, ['end_date' => '2027-07-01'])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->assertEquals($before, $this->termRow($term));
        $this->patchJson($path, ['name_en' => null, 'term_order' => 2, 'end_date' => '2026-12-23'])->assertOk()->assertExactJson(['data' => [
            'id' => $term, 'academic_year_id' => $year, 'name_ar' => 'الفصل 1', 'name_en' => null, 'term_order' => 2,
            'start_date' => self::DATES['start_date'], 'end_date' => '2026-12-23', 'is_current' => false, 'is_locked' => false,
        ]]);
    }

    public function test_an_identical_patch_preserves_the_entire_row_including_timestamps(): void
    {
        $year = $this->createYear('Year');
        $term = $this->createTerm($year, 1);
        $before = $this->termRow($term);

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web')
            ->patchJson($this->termsUri($year).'/'.$term, ['name_ar' => ' الفصل 1 ', 'term_order' => 1, ...self::DATES])->assertOk();

        $this->assertEquals($before, $this->termRow($term));
    }

    public function test_a_locked_year_blocks_creation_edits_and_changes_to_the_current_term(): void
    {
        $year = $this->createYear('Locked year', ['is_locked' => true]);
        $current = $this->createTerm($year, 1, ['is_current' => true]);
        $other = $this->createTerm($year, 2);
        $before = DB::table('academic_terms')->orderBy('id')->get()->all();
        $path = $this->termsUri($year);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->postJson($path, $this->payload(['term_order' => 3]))->assertConflict()->assertJsonPath('message', 'The academic year is locked.');
        $this->patchJson($path.'/'.$other, ['name_ar' => 'مرفوض'])->assertConflict()->assertJsonPath('message', 'The academic year is locked.');
        $this->put($path.'/'.$other.'/current')->assertConflict()->assertJsonPath('message', 'The academic year is locked.');
        $this->put($path.'/'.$current.'/current')->assertOk();
        $this->assertEquals($before, DB::table('academic_terms')->orderBy('id')->get()->all());
    }

    public function test_a_locked_term_cannot_be_edited_or_selected_but_can_be_replaced_as_current(): void
    {
        $year = $this->createYear('Editable year');
        $current = $this->createTerm($year, 1, ['is_current' => true, 'is_locked' => true]);
        $locked = $this->createTerm($year, 2, ['is_locked' => true]);
        $target = $this->createTerm($year, 3);
        $before = $this->termRow($current);
        $path = $this->termsUri($year);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($path.'/'.$current, ['name_ar' => 'مرفوض'])->assertConflict()->assertJsonPath('message', 'The academic term is locked.');
        $this->put($path.'/'.$locked.'/current')->assertConflict()->assertJsonPath('message', 'A locked academic term cannot be selected as current.');
        $this->put($path.'/'.$current.'/current')->assertOk()->assertJsonPath('data.is_locked', true);
        $this->assertEquals($before, $this->termRow($current));

        $this->put($path.'/'.$target.'/current')->assertOk()->assertJsonPath('data.is_current', true);
        $after = $this->termRow($current);
        $this->assertFalse($after->is_current);
        $before->is_current = false;
        $before->updated_at = $after->updated_at;
        $this->assertEquals($before, $after);
    }

    public function test_linked_teacher_assignments_block_actual_date_changes_but_allow_renaming(): void
    {
        $year = $this->createYear('Year with assignments');
        $term = $this->createTerm($year, 1);
        $assignment = $this->createTeacherAssignment($year, $term);
        $originalAssignment = DB::table('teacher_class_assignments')->find($assignment);
        $originalTerm = $this->termRow($term);
        $path = $this->termsUri($year).'/'.$term;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($path, ['end_date' => '2026-12-21'])->assertConflict()
            ->assertJsonPath('message', 'The academic term dates cannot change while teacher assignments exist.');
        $this->assertEquals($originalTerm, $this->termRow($term));
        $this->patchJson($path, ['name_ar' => 'اسم معدل', ...self::DATES])->assertOk()->assertJsonPath('data.name_ar', 'اسم معدل');
        $this->assertEquals($originalAssignment, DB::table('teacher_class_assignments')->find($assignment));
    }

    public function test_current_selection_initializes_and_switches_per_year_and_repeating_it_does_not_write(): void
    {
        $year = $this->createYear('First year');
        $other = $this->createYear('Other year', ['is_current' => true]);
        $first = $this->createTerm($year, 1);
        $second = $this->createTerm($year, 2);
        $otherTerm = $this->createTerm($other, 1, ['is_current' => true]);
        $beforeOther = $this->termRow($otherTerm);
        $years = DB::table('academic_years')->orderBy('id')->get()->all();
        $path = $this->termsUri($year);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->put($path.'/'.$first.'/current')->assertOk()->assertJsonPath('data.is_current', true);
        $this->assertTrue($this->termRow($first)->is_current);
        $this->put($path.'/'.$second.'/current')->assertOk()->assertJsonPath('data.is_current', true);
        $this->assertFalse($this->termRow($first)->is_current);
        $this->assertEquals($beforeOther, $this->termRow($otherTerm));
        $this->assertEquals($years, DB::table('academic_years')->orderBy('id')->get()->all());

        $before = DB::table('academic_terms')->orderBy('id')->get()->all();
        $updates = [];
        DB::connection()->beforeExecuting(function (string $sql) use (&$updates): void {
            if (str_starts_with($sql, 'update "public"."academic_terms"')) {
                $updates[] = $sql;
            }
        });
        $this->put($path.'/'.$second.'/current')->assertOk();
        $this->assertSame([], $updates);
        $this->assertEquals($before, DB::table('academic_terms')->orderBy('id')->get()->all());
    }

    public function test_current_selection_rejects_a_body_and_query_parameters(): void
    {
        $year = $this->createYear('Year');
        $term = $this->createTerm($year, 1);
        $path = $this->termsUri($year).'/'.$term.'/current';
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->putJson($path, ['is_current' => true])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->call('PUT', $path, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertUnprocessable();
        $this->put($path.'?is_current=1')->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertFalse($this->termRow($term)->is_current);
    }

    public function test_failed_second_switch_write_rolls_back_the_first_write(): void
    {
        $year = $this->createYear('Year');
        $this->createTerm($year, 1, ['is_current' => true]);
        $target = $this->createTerm($year, 2);
        $before = DB::table('academic_terms')->orderBy('id')->get()->all();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        config(['app.debug' => true]);
        Exceptions::fake();
        $currentDuringSwitch = null;

        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use ($year, $target, &$currentDuringSwitch): void {
            if (str_starts_with($sql, 'update "public"."academic_terms"') && (int) end($bindings) === $target) {
                $currentDuringSwitch = DB::table('academic_terms')->where('academic_year_id', $year)->where('is_current', true)->count();
                DB::select('SELECT 1 / 0');
            }
        });

        $this->put($this->termsUri($year).'/'.$target.'/current')->assertStatus(500)
            ->assertExactJson(['message' => 'The academic terms are temporarily unavailable.']);
        Exceptions::assertReported(fn (QueryException $error): bool => $error->getCode() === '22012');
        $this->assertSame(0, $currentDuringSwitch);
        $this->assertEquals($before, DB::table('academic_terms')->orderBy('id')->get()->all());
    }

    public function test_a_real_postgresql_table_lock_conflict_during_term_selection_returns_409(): void
    {
        $year = $this->createYear('Year');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $name = 'academic_term_contention';
        $config = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($config);
        config(["database.connections.{$name}" => $config, 'app.debug' => true]);
        Exceptions::fake();
        $other = DB::connection($name);

        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $name);
            $session = $other->selectOne('SELECT host(inet_server_addr()) AS host, current_schema() AS schema_name');
            $this->assertSame(DatabaseSafetyGuard::EXPECTED_HOST, $session->host);
            $this->assertSame('public', $session->schema_name);
            $other->beginTransaction();
            $other->statement('LOCK TABLE public.academic_terms IN EXCLUSIVE MODE NOWAIT');

            $this->put($this->termsUri($year).'/1/current')->assertConflict()
                ->assertExactJson(['message' => 'The academic term conflicts with another change.']);
            Exceptions::assertReported(fn (QueryException $error): bool => $error->getCode() === '55P03'
                && $error->getSql() === 'LOCK TABLE public.academic_terms IN ROW EXCLUSIVE MODE NOWAIT');
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertDatabaseCount('academic_terms', 0);
    }

    public function test_authenticated_writes_require_csrf_for_all_term_mutations(): void
    {
        $year = $this->createYear('Year');
        $term = $this->createTerm($year, 1);
        $path = $this->termsUri($year);
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $sessionId);

        $this->postJson($path, $this->payload(['term_order' => 2]))->assertStatus(419);
        $this->patchJson($path.'/'.$term, ['name_ar' => 'مرفوض'])->assertStatus(419);
        $this->put($path.'/'.$term.'/current')->assertStatus(419)->assertJsonPath('message', 'CSRF token mismatch.');
        $this->assertDatabaseCount('academic_terms', 1);
        $this->assertFalse($this->termRow($term)->is_current);

        $session->flush();
        Auth::forgetGuards();
        $headers = ['X-CSRF-TOKEN' => $token];
        $this->postJson($path, $this->payload(['term_order' => 2, 'start_date' => '2027-01-05', 'end_date' => '2027-03-20']), $headers)->assertCreated();
        $this->patchJson($path.'/'.$term, ['name_ar' => 'مسموح'], $headers)->assertOk();
        $this->put($path.'/'.$term.'/current', [], $headers)->assertOk()->assertJsonPath('data.is_current', true);
    }

    public function test_term_writes_leave_years_school_profile_settings_and_rbac_unchanged(): void
    {
        $year = $this->createYear('Year');
        $this->createYear('Other year', ['is_current' => true]);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'Unchanged school']);
        DB::table('school_settings')->insert(['key' => 'academic.terms_count', 'value' => '2', 'type' => 'integer', 'group' => 'academic']);
        $tables = ['academic_years', 'school_profile', 'school_settings', 'users', 'roles', 'permissions', 'role_user', 'permission_role'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->get()->all();
        }

        $path = $this->termsUri($year);
        $term = $this->postJson($path, $this->payload())->assertCreated()->json('data.id');
        $this->patchJson($path.'/'.$term, ['name_ar' => 'تعديل'])->assertOk();
        $this->put($path.'/'.$term.'/current')->assertOk();

        foreach ($tables as $table) {
            $this->assertEqualsCanonicalizing($before[$table], DB::table($table)->get()->all());
        }
    }

    private function termsUri(int $year): string
    {
        return "/api/academic/years/{$year}/terms";
    }

    private function createYear(string $name, array $attributes = []): int
    {
        // The first fixture year uses the base dates. Each later one moves forward a year so calendars never overlap.
        $shift = $this->fixtureYears++;

        return DB::table('academic_years')->insertGetId([
            'name' => $name, 'start_date' => (2026 + $shift).'-09-01', 'end_date' => (2027 + $shift).'-06-30', ...$attributes,
        ]);
    }

    private function createTerm(int $year, int $order, array $attributes = []): int
    {
        // Terms of one year are laid out one after another by order, relative to the year's own start.
        $shift = (int) substr((string) DB::table('academic_years')->where('id', $year)->value('start_date'), 0, 4) - 2026;
        $windows = [
            1 => ['09-01', '12-20', 0], 2 => ['01-05', '03-20', 1], 3 => ['04-01', '06-20', 1], 4 => ['06-21', '06-25', 1],
        ];
        [$start, $end, $yearOffset] = $windows[$order] ?? ['06-26', '06-29', 1];

        return DB::table('academic_terms')->insertGetId([
            'academic_year_id' => $year, 'name_ar' => 'الفصل '.$order, 'term_order' => $order,
            'start_date' => (2026 + $shift + $yearOffset).'-'.$start, 'end_date' => (2026 + $shift + $yearOffset).'-'.$end,
            'updated_at' => '2025-01-01 00:00:00+00', ...$attributes,
        ]);
    }

    private function termRow(int $id): object
    {
        return DB::table('academic_terms')->find($id);
    }

    private function payload(array $attributes = []): array
    {
        return ['name_ar' => 'الفصل الدراسي', 'term_order' => 1, ...self::DATES, ...$attributes];
    }

    private function createTeacherAssignment(int $year, int $term): int
    {
        $stage = DB::table('educational_stages')->insertGetId(['code' => 'stage', 'name_ar' => 'مرحلة', 'display_order' => 1]);
        $grade = DB::table('grade_levels')->insertGetId(['educational_stage_id' => $stage, 'code' => 'grade', 'name_ar' => 'صف', 'level_order' => 1]);
        $section = DB::table('class_sections')->insertGetId(['academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => 'A', 'name_ar' => 'شعبة']);
        $subject = DB::table('subjects')->insertGetId(['code' => 'subject', 'name_ar' => 'مادة']);
        DB::table('curriculum_subjects')->insert(['academic_year_id' => $year, 'grade_level_id' => $grade, 'subject_id' => $subject]);
        $teacher = DB::table('teachers')->insertGetId(['employee_number' => 'employee', 'name_ar' => 'معلم']);

        return DB::table('teacher_class_assignments')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'grade_level_id' => $grade,
            'class_section_id' => $section, 'subject_id' => $subject, 'teacher_id' => $teacher,
            ...self::DATES, 'is_active' => false,
        ]);
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'term-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
        $user->roles()->attach($role);

        foreach ($permissions as $name) {
            $permission = Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']);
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
