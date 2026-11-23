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

class ClassSectionTest extends TestCase
{
    use DatabaseTransactions;

    private const VIEW = 'academic.sections.view';

    private const MANAGE = 'academic.sections.manage';

    private const PASSWORD = 'class-section-fixture-password';

    public function test_guests_receive_json_401_for_all_section_routes(): void
    {
        $this->enforceCsrf();
        $path = $this->sectionsUri(1);

        $this->get($path)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->get($path.'/1')->assertUnauthorized();
        $this->postJson($path, $this->payload(1))->assertUnauthorized();
        $this->patchJson($path.'/1', ['is_active' => false])->assertUnauthorized();
        $this->assertDatabaseCount('class_sections', 0);
    }

    public function test_school_admin_without_explicit_grants_has_no_access(): void
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]);
        $user->roles()->attach($role);
        $this->actingAs($user, 'web');
        $this->enforceCsrf();
        $path = $this->sectionsUri(1);

        $this->get($path)->assertForbidden()->assertJsonStructure(['message']);
        $this->get($path.'/1')->assertForbidden();
        $this->postJson($path, $this->payload(1))->assertForbidden();
        $this->patchJson($path.'/1', ['is_active' => false])->assertForbidden();
        $this->assertDatabaseCount('class_sections', 0);
    }

    public function test_view_and_manage_permissions_are_independent(): void
    {
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade);
        $path = $this->sectionsUri($year);
        $payload = $this->payload($grade, ['section_code' => 'B']);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson($path)->assertOk();
        $this->getJson($path.'/'.$section)->assertOk();
        $this->postJson($path, $payload)->assertForbidden();
        $this->patchJson($path.'/'.$section, ['name_ar' => 'مرفوض'])->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->getJson($path)->assertForbidden();
        $this->getJson($path.'/'.$section)->assertForbidden();
        $this->postJson($path, $payload)->assertCreated();
        $this->patchJson($path.'/'.$section, ['name_ar' => 'مسموح'])->assertOk();
    }

    public function test_authenticated_section_writes_require_valid_csrf_tokens(): void
    {
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade);
        $before = $this->sectionRow($section);
        $path = $this->sectionsUri($year);
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $sessionId);

        $payload = $this->payload($grade, ['section_code' => 'B']);
        $this->postJson($path, $payload)->assertStatus(419)->assertJsonPath('message', 'CSRF token mismatch.');
        $this->patchJson($path.'/'.$section, ['is_active' => false], ['X-CSRF-TOKEN' => 'invalid'])->assertStatus(419);
        $this->assertDatabaseCount('class_sections', 1);
        $this->assertEquals($before, $this->sectionRow($section));

        $session->flush();
        Auth::forgetGuards();
        $headers = ['X-CSRF-TOKEN' => $token];
        $this->postJson($path, $payload, $headers)->assertCreated();
        $this->patchJson($path.'/'.$section, ['is_active' => false], $headers)->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_existing_year_without_sections_returns_an_empty_list(): void
    {
        $year = $this->createYear();
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web')->get($this->sectionsUri($year))
            ->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
    }

    public function test_list_and_detail_are_year_scoped_and_include_inactive_sections_in_order(): void
    {
        $year = $this->createYear();
        $otherYear = $this->createYear(2025);
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $otherGrade = $this->createGrade($stage, ['code' => 'G-2', 'level_order' => 2]);
        $third = $this->createSection($year, $otherGrade);
        $second = $this->createSection($year, $grade, ['section_code' => 'B']);
        $first = $this->createSection($year, $grade, [
            'is_active' => false, 'name_en' => 'Section A', 'capacity' => 30, 'room_number' => 'R-12', 'gender' => 'mixed',
        ]);
        $this->createSection($otherYear, $grade);
        $path = $this->sectionsUri($year);
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');

        $firstData = [
            'id' => $first, 'academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => 'A',
            'name_ar' => 'الشعبة أ', 'name_en' => 'Section A', 'capacity' => 30, 'room_id' => null, 'room_number' => 'R-12', 'gender' => 'mixed', 'is_active' => false,
        ];
        $this->getJson($path)->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $first)->assertJsonPath('data.1.id', $second)->assertJsonPath('data.2.id', $third);
        $this->getJson($path.'/'.$first)->assertOk()->assertExactJson(['data' => $firstData]);
        $this->getJson($path.'?grade_level_id='.$otherGrade)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $third);
        $this->getJson($path.'?grade_level_id=00'.$otherGrade)->assertOk()->assertJsonPath('data.0.id', $third);
        $this->getJson($path.'?grade_level_id='.PHP_INT_MAX)->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
    }

    public function test_list_rejects_invalid_bigint_filters_and_other_parameters(): void
    {
        $path = $this->sectionsUri($this->createYear());
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');

        foreach (['0', '-1', '1.0', 'true', '9223372036854775808', '%201%20', ''] as $filter) {
            $this->getJson($path.'?grade_level_id='.$filter)->assertUnprocessable()->assertJsonValidationErrors('grade_level_id');
        }
        foreach (['grade_level_id[]=1', 'other=1', 'grade.level.id=1', 'grade_level_id=1&other=2', 'grade_level_id=1&grade_level_id=2'] as $query) {
            $this->getJson($path.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors('grade_level_id');
        }
    }

    public function test_missing_year_grade_section_and_mismatched_section_ownership_return_404(): void
    {
        config(['app.debug' => false]);
        $year = $this->createYear();
        $otherYear = $this->createYear(2025);
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($otherYear, $grade);
        $before = $this->sectionRow($section);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $missing = $this->sectionsUri(PHP_INT_MAX);
        $yearError = ['message' => 'The academic year was not found.'];

        $this->get($missing)->assertNotFound()->assertExactJson($yearError);
        $this->getJson($missing.'/'.$section)->assertNotFound()->assertExactJson($yearError);
        $this->postJson($missing, $this->payload($grade))->assertNotFound()->assertExactJson($yearError);
        $this->patchJson($missing.'/'.$section, ['is_active' => false])->assertNotFound()->assertExactJson($yearError);
        $this->getJson('/api/academic/years/9223372036854775808/sections')->assertNotFound()->assertExactJson($yearError);

        $path = $this->sectionsUri($year);
        $this->postJson($path, $this->payload(PHP_INT_MAX))->assertNotFound()
            ->assertExactJson(['message' => 'The grade level was not found.']);
        $sectionError = ['message' => 'The class section was not found in this academic year.'];
        foreach ([$section, PHP_INT_MAX, 0, '9223372036854775808'] as $id) {
            $this->getJson($path.'/'.$id)->assertNotFound()->assertExactJson($sectionError);
            $this->patchJson($path.'/'.$id, ['is_active' => false])->assertNotFound()->assertExactJson($sectionError);
        }
        $this->assertEquals($before, $this->sectionRow($section));
    }

    public function test_creation_in_a_noncurrent_year_without_terms_normalizes_fields_and_creates_no_dependents(): void
    {
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $path = $this->sectionsUri($year);
        $response = $this->postJson($path, $this->payload($grade, [
            'section_code' => ' Sec-A ', 'name_ar' => ' الشعبة أ ', 'name_en' => ' Section A ',
            'capacity' => 32767, 'room_number' => ' R-12 ', 'gender' => 'girls',
        ]))->assertCreated();
        $id = $response->json('data.id');
        $this->assertIsInt($id);
        $data = [
            'id' => $id, 'academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => 'Sec-A',
            'name_ar' => 'الشعبة أ', 'name_en' => 'Section A', 'capacity' => 32767, 'room_id' => null, 'room_number' => 'R-12', 'gender' => 'girls', 'is_active' => true,
        ];
        $response->assertExactJson(['data' => $data]);
        $this->assertDatabaseHas('class_sections', $data);
        $this->postJson($path, $this->payload($grade, ['name_en' => ' ', 'room_number' => '', 'capacity' => null, 'gender' => null]))
            ->assertCreated()->assertJsonPath('data.name_en', null)->assertJsonPath('data.room_number', null)
            ->assertJsonPath('data.capacity', null)->assertJsonPath('data.gender', null);

        $this->assertDatabaseHas('academic_years', ['id' => $year, 'is_current' => false]);
        $this->assertDatabaseCount('grade_levels', 1);
        $this->assertDatabaseCount('class_sections', 2);
        foreach (['academic_terms', 'student_enrollments', 'teacher_class_assignments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_duplicate_codes_conflict_even_when_inactive_but_are_reusable_in_other_grades_or_years(): void
    {
        config(['app.debug' => true]);
        $year = $this->createYear();
        $otherYear = $this->createYear(2025);
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $otherGrade = $this->createGrade($stage, ['code' => 'G-2', 'level_order' => 2]);
        $active = $this->createSection($year, $grade);
        $inactive = $this->createSection($year, $grade, ['section_code' => 'B', 'is_active' => false]);
        $before = $this->rows('class_sections');
        $path = $this->sectionsUri($year);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $error = ['message' => 'A class section with that code already exists for this year and grade.'];

        foreach ([' A ', 'B'] as $code) {
            $this->postJson($path, $this->payload($grade, ['section_code' => $code]))->assertConflict()->assertExactJson($error);
        }
        $this->assertSame($before, $this->rows('class_sections'));
        $this->assertTrue($this->sectionRow($active)->is_active);
        $this->assertFalse($this->sectionRow($inactive)->is_active);

        $this->postJson($path, $this->payload($otherGrade))->assertCreated()->assertJsonPath('data.grade_level_id', $otherGrade);
        $this->postJson($this->sectionsUri($otherYear), $this->payload($grade))->assertCreated()->assertJsonPath('data.academic_year_id', $otherYear);
        $this->assertDatabaseCount('class_sections', 4);
    }

    public function test_locked_year_allows_reads_but_rejects_creation_and_all_updates_including_no_op(): void
    {
        config(['app.debug' => false]);
        $year = $this->createYear(locked: true);
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade);
        $path = $this->sectionsUri($year);
        $before = $this->sectionRow($section);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $error = ['message' => 'The academic year is locked.'];

        $this->getJson($path)->assertOk()->assertJsonPath('data.0.id', $section);
        $this->getJson($path.'/'.$section)->assertOk();
        $this->postJson($path, $this->payload($grade, ['section_code' => 'B']))->assertConflict()->assertExactJson($error);
        foreach ([['name_ar' => 'مرفوض'], ['name_ar' => $before->name_ar], ['is_active' => false]] as $attributes) {
            $this->patchJson($path.'/'.$section, $attributes)->assertConflict()->assertExactJson($error);
        }
        $this->assertEquals($before, $this->sectionRow($section));
        $this->assertDatabaseCount('class_sections', 1);
    }

    public function test_inactive_parents_block_creation_and_activation_but_allow_corrections_and_deactivation(): void
    {
        config(['app.debug' => false]);
        $year = $this->createYear();
        $inactiveStageGrade = $this->createGrade($this->createStage(active: false));
        $inactiveGrade = $this->createGrade($this->createStage('middle'), ['is_active' => false]);
        $path = $this->sectionsUri($year);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');

        foreach ([
            [$inactiveStageGrade, 'The educational stage is inactive.'],
            [$inactiveGrade, 'The grade level is inactive.'],
        ] as [$grade, $message]) {
            $section = $this->createSection($year, $grade);
            $detail = $path.'/'.$section;
            $error = ['message' => $message];
            $this->getJson($detail)->assertOk()->assertJsonPath('data.is_active', true);
            $this->postJson($path, $this->payload($grade, ['section_code' => 'B']))->assertConflict()->assertExactJson($error);
            $this->patchJson($detail, ['is_active' => true])->assertConflict()->assertExactJson($error);
            $this->patchJson($detail, ['name_ar' => ' تصحيح ', 'room_number' => ' R-2 '])
                ->assertOk()->assertJsonPath('data.name_ar', 'تصحيح')->assertJsonPath('data.room_number', 'R-2')->assertJsonPath('data.is_active', true);
            $this->patchJson($detail, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
            $this->patchJson($detail, ['is_active' => true])->assertConflict()->assertExactJson($error);
            $this->assertFalse($this->sectionRow($section)->is_active);
        }
        $this->assertDatabaseCount('class_sections', 2);
    }

    public function test_legacy_stage_sections_are_readable_and_all_writes_are_rejected(): void
    {
        config(['app.debug' => false]);
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage('Primary'));
        $section = $this->createSection($year, $grade);
        $path = $this->sectionsUri($year);
        $tables = ['educational_stages', 'grade_levels', 'class_sections'];
        $before = $this->rows(...$tables);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $error = ['message' => 'Class sections cannot be written under an educational stage with an unmapped legacy code.'];

        $this->getJson($path)->assertOk()->assertJsonPath('data.0.id', $section);
        $this->getJson($path.'/'.$section)->assertOk();
        $this->postJson($path, $this->payload($grade, ['section_code' => 'B']))->assertConflict()->assertExactJson($error);
        $this->patchJson($path.'/'.$section, ['name_ar' => 'مرفوض'])->assertConflict()->assertExactJson($error);
        $this->patchJson($path.'/'.$section, ['is_active' => false])->assertConflict()->assertExactJson($error);
        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_writes_enforce_strict_json_types_lengths_and_enum_values(): void
    {
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade);
        $path = $this->sectionsUri($year);
        $detail = $path.'/'.$section;
        $before = $this->sectionRow($section);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach (['grade_level_id', 'section_code', 'name_ar'] as $field) {
            $payload = $this->payload($grade);
            unset($payload[$field]);
            $this->postJson($path, $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        foreach ([(string) $grade, 0, -1, true, null, [$grade]] as $invalidId) {
            $this->postJson($path, $this->payload($grade, ['grade_level_id' => $invalidId]))
                ->assertUnprocessable()->assertJsonValidationErrors('grade_level_id');
        }
        $headers = ['CONTENT_TYPE' => 'application/json'];
        foreach (["{$grade}.0", '9223372036854775808'] as $invalidId) {
            $body = '{"grade_level_id":'.$invalidId.',"section_code":"B","name_ar":"Section"}';
            $this->call('POST', $path, [], [], [], $headers, $body)->assertUnprocessable()->assertJsonValidationErrors('grade_level_id');
        }
        foreach (['   ', str_repeat('أ', 51), "A\0", 1, null] as $code) {
            $this->postJson($path, $this->payload($grade, ['section_code' => $code]))
                ->assertUnprocessable()->assertJsonValidationErrors('section_code');
        }
        foreach ([
            ['name_ar', "\u{00A0}"], ['name_ar', str_repeat('أ', 101)], ['name_ar', null], ['name_ar', 1],
            ['name_en', str_repeat('a', 101)], ['name_en', "\0"], ['name_en', ['English']],
            ['room_number', str_repeat('a', 51)], ['room_number', "R\0"], ['room_number', 12],
            ['gender', ''], ['gender', 'boys '], ['gender', 'unknown'], ['gender', true],
            ['capacity', ''], ['capacity', '  '], ['capacity', '1'], ['capacity', true],
            ['capacity', 0], ['capacity', -1], ['capacity', 32768],
        ] as [$field, $value]) {
            $this->postJson($path, $this->payload($grade, [$field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->patchJson($detail, [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        foreach (['1.0', '1.5'] as $decimal) {
            $this->call('PATCH', $detail, [], [], [], $headers, '{"capacity":'.$decimal.'}')
                ->assertUnprocessable()->assertJsonValidationErrors('capacity');
        }
        foreach ([0, 1, 'true', 'false', null, []] as $active) {
            $this->patchJson($detail, ['is_active' => $active])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        }
        $this->assertEquals($before, $this->sectionRow($section));
        $this->assertDatabaseCount('class_sections', 1);

        $code = str_repeat('أ', 50);
        $name = str_repeat('أ', 100);
        $room = str_repeat('R', 50);
        $this->postJson($path, $this->payload($grade, ['section_code' => $code, 'name_ar' => $name, 'room_number' => $room, 'capacity' => 1]))
            ->assertCreated()->assertJsonPath('data.section_code', $code)->assertJsonPath('data.name_ar', $name)
            ->assertJsonPath('data.room_number', $room)->assertJsonPath('data.capacity', 1);
    }

    public function test_writes_reject_malformed_payloads_non_json_types_and_immutable_fields(): void
    {
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade);
        $before = $this->sectionRow($section);
        $path = $this->sectionsUri($year);
        $detail = $path.'/'.$section;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $headers = ['CONTENT_TYPE' => 'application/json'];

        $this->post($path, $this->payload($grade))->assertStatus(415);
        $this->patch($detail, ['name_ar' => 'مرفوض'])->assertStatus(415);
        $this->call('POST', $path, [], [], [], $headers, '{"section_code":')->assertUnprocessable()->assertJsonValidationErrors('payload');
        foreach (['{}', '[]', 'null'] as $body) {
            $this->call('PATCH', $detail, [], [], [], $headers, $body)->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->patchJson($detail.'?is_active=false', ['name_ar' => 'مرفوض'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        foreach (['id', 'academic_year_id', 'academic_term_id', 'educational_stage_id', 'created_at', 'updated_at', 'unexpected'] as $field) {
            $this->postJson($path, $this->payload($grade, [$field => 1]))->assertUnprocessable()->assertJsonValidationErrors('payload');
            $this->patchJson($detail, [$field => 1])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->postJson($path, $this->payload($grade, ['is_active' => false]))->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson($detail, ['grade_level_id' => $grade])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson($detail, ['section_code' => 'B'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertEquals($before, $this->sectionRow($section));
        $this->assertDatabaseCount('class_sections', 1);
    }

    public function test_partial_metadata_corrections_preserve_omitted_fields_and_can_clear_optional_names(): void
    {
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade, ['name_en' => 'Section A', 'room_number' => 'R-1', 'gender' => 'mixed', 'capacity' => 15]);
        $path = $this->sectionsUri($year).'/'.$section;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($path, ['name_ar' => ' اسم مصحح ', 'room_number' => ' R-2 '])->assertOk()->assertExactJson(['data' => [
            'id' => $section, 'academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => 'A', 'name_ar' => 'اسم مصحح',
            'name_en' => 'Section A', 'capacity' => 15, 'room_id' => null, 'room_number' => 'R-2', 'gender' => 'mixed', 'is_active' => true,
        ]]);
        $this->patchJson($path, ['name_en' => '', 'room_number' => '   '])->assertOk()
            ->assertJsonPath('data.name_en', null)->assertJsonPath('data.room_number', null);
        $this->assertDatabaseHas('class_sections', ['id' => $section, 'name_en' => null, 'room_number' => null, 'gender' => 'mixed']);
    }

    public function test_no_op_keeps_timestamps_and_locks_rows_in_parent_first_order(): void
    {
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade, ['gender' => 'mixed']);
        $before = $this->sectionRow($section);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $writes = [];
        $this->recordSectionUpdates($writes);
        $locks = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$locks): void {
            if (preg_match('/from "public"\."([a-z_]+)".* for (share|update) nowait\z/', $sql, $matches)) {
                $locks[] = [$matches[1], $matches[2]];
            }
        });

        $this->patchJson($this->sectionsUri($year).'/'.$section, [
            'name_ar' => ' الشعبة أ ', 'room_number' => '', 'gender' => 'mixed', 'is_active' => true,
        ])->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertSame([
            ['academic_years', 'share'], ['educational_stages', 'share'], ['grade_levels', 'share'], ['class_sections', 'update'],
        ], $locks);
        $this->assertSame([], $writes);
        $this->assertEquals($before, $this->sectionRow($section));
    }

    public function test_numeric_capacity_cannot_be_set_or_reduced_below_active_enrollment_count(): void
    {
        config(['app.debug' => false]);
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade);
        $otherSection = $this->createSection($year, $grade, ['section_code' => 'B']);
        $this->createEnrollment($year, $grade, $section);
        $this->createEnrollment($year, $grade, $section);
        $this->createEnrollment($year, $grade, $section, 'withdrawn');
        $this->createEnrollment($year, $grade, $otherSection);
        $this->createTeacherAssignment($year, $grade, $section, active: true);
        $tables = ['student_enrollments', 'teacher_class_assignments'];
        $before = $this->rows(...$tables);
        $path = $this->sectionsUri($year).'/'.$section;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $error = ['message' => 'The capacity is below the active enrollment count.'];

        $this->patchJson($path, ['capacity' => 1])->assertConflict()->assertExactJson($error);
        $this->assertNull($this->sectionRow($section)->capacity);
        $this->patchJson($path, ['capacity' => 2])->assertOk()->assertJsonPath('data.capacity', 2);
        $limited = $this->sectionRow($section);
        $this->patchJson($path, ['capacity' => 1, 'name_ar' => 'مرفوض'])->assertConflict()->assertExactJson($error);
        $this->assertEquals($limited, $this->sectionRow($section));
        $this->patchJson($path, ['capacity' => null])->assertOk()->assertJsonPath('data.capacity', null);
        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_gender_can_change_before_enrollment_and_is_immutable_after_active_or_historical_enrollment(): void
    {
        config(['app.debug' => false]);
        $year = $this->createYear();
        $grade = $this->createGrade($this->createStage());
        $active = $this->createSection($year, $grade);
        $historical = $this->createSection($year, $grade, ['section_code' => 'B', 'gender' => 'girls']);
        $path = $this->sectionsUri($year);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($path.'/'.$active, ['gender' => 'boys'])->assertOk()->assertJsonPath('data.gender', 'boys');
        $this->patchJson($path.'/'.$active, ['gender' => null])->assertOk()->assertJsonPath('data.gender', null);
        $this->patchJson($path.'/'.$active, ['gender' => 'mixed'])->assertOk()->assertJsonPath('data.gender', 'mixed');
        $this->createEnrollment($year, $grade, $active);
        $this->createEnrollment($year, $grade, $historical, 'withdrawn');
        $tables = ['class_sections', 'student_enrollments', 'students'];
        $before = $this->rows(...$tables);
        $error = ['message' => 'The class section gender cannot change after an enrollment exists.'];

        $this->patchJson($path.'/'.$active, ['gender' => 'girls'])->assertConflict()->assertExactJson($error);
        $this->patchJson($path.'/'.$historical, ['gender' => null])->assertConflict()->assertExactJson($error);
        $this->patchJson($path.'/'.$active, ['gender' => 'mixed'])->assertOk()->assertJsonPath('data.gender', 'mixed');
        $this->patchJson($path.'/'.$historical, ['gender' => 'girls'])->assertOk()->assertJsonPath('data.gender', 'girls');
        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_active_student_enrollment_blocks_deactivation_and_preserves_the_entire_request_state(): void
    {
        config(['app.debug' => false]);
        $year = $this->createYear(2025);
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade);
        $this->createEnrollment($year, $grade, $section, date: '2025-09-01');
        $tables = ['class_sections', 'student_enrollments', 'academic_years', 'educational_stages', 'grade_levels'];
        $before = $this->rows(...$tables);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($this->sectionsUri($year).'/'.$section, ['is_active' => false, 'room_number' => 'R-9'])
            ->assertConflict()->assertExactJson(['message' => 'The class section has active student enrollments.']);

        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_active_teacher_assignment_blocks_deactivation_even_with_a_past_end_date(): void
    {
        config(['app.debug' => false]);
        $year = $this->createYear(2025);
        $grade = $this->createGrade($this->createStage());
        $section = $this->createSection($year, $grade);
        $this->createTeacherAssignment($year, $grade, $section, active: true);
        $tables = ['class_sections', 'teacher_class_assignments', 'curriculum_subjects'];
        $before = $this->rows(...$tables);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($this->sectionsUri($year).'/'.$section, ['is_active' => false])
            ->assertConflict()->assertExactJson(['message' => 'The class section has active teacher assignments.']);

        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_historical_enrollments_inactive_assignments_and_transfers_survive_deactivation_and_reactivation(): void
    {
        $year = $this->createYear(2025);
        $grade = $this->createGrade($this->createStage());
        $from = $this->createSection($year, $grade);
        $to = $this->createSection($year, $grade, ['section_code' => 'B']);
        $student = $this->createStudent();
        $fromEnrollment = $this->createEnrollment($year, $grade, $from, 'transferred', $student, '2025-09-01');
        $toEnrollment = $this->createEnrollment($year, $grade, $to, 'withdrawn', $student, '2025-12-01');
        $operator = $this->userWithPermissions(self::MANAGE);
        $this->actingAs($operator, 'web');
        DB::table('student_section_transfers')->insert([
            'student_id' => $student, 'academic_year_id' => $year, 'from_enrollment_id' => $fromEnrollment,
            'to_enrollment_id' => $toEnrollment, 'from_class_section_id' => $from, 'to_class_section_id' => $to,
            'transfer_date' => '2025-12-01', 'transferred_by_user_id' => $operator->id,
        ]);
        $this->createTeacherAssignment($year, $grade, $from, active: false);
        $tables = ['student_enrollments', 'student_section_transfers', 'curriculum_subjects', 'teacher_class_assignments', 'educational_stages', 'grade_levels', 'academic_years'];
        $before = $this->rows(...$tables);
        $other = $this->sectionRow($to);
        $path = $this->sectionsUri($year).'/'.$from;

        $this->patchJson($path, ['name_ar' => 'اسم مصحح'])->assertOk();
        $this->patchJson($path, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertSame($before, $this->rows(...$tables));
        $this->patchJson($path, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertSame($before, $this->rows(...$tables));
        $this->assertEquals($other, $this->sectionRow($to));
        $this->assertDatabaseCount('class_sections', 2);
    }

    public function test_parent_activation_changes_do_not_cascade_to_sections(): void
    {
        $year = $this->createYear();
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $this->createSection($year, $grade);
        $this->createSection($year, $grade, ['section_code' => 'B', 'is_active' => false]);
        $before = $this->rows('class_sections');
        $this->actingAs($this->userWithPermissions('academic.stages.manage', 'academic.grades.manage'), 'web');
        $stagePath = '/api/academic/stages/'.$stage;
        $gradePath = $stagePath.'/grades/'.$grade;

        foreach ([$gradePath, $stagePath] as $path) {
            $this->patchJson($path, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
            $this->assertSame($before, $this->rows('class_sections'));
            $this->patchJson($path, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
            $this->assertSame($before, $this->rows('class_sections'));
        }
    }

    public function test_real_postgresql_year_and_section_table_locks_return_sanitized_nowait_conflicts(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $name = 'class_section_contention';
        $config = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($config);
        config(["database.connections.{$name}" => $config, 'app.debug' => true]);
        Exceptions::fake();
        $other = DB::connection($name);
        $error = ['message' => 'The class section conflicts with another change.'];

        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $name);
            $session = $other->selectOne('SELECT host(inet_server_addr()) AS host, current_schema() AS schema_name');
            $this->assertSame(DatabaseSafetyGuard::EXPECTED_HOST, $session->host);
            $this->assertSame('public', $session->schema_name);
            $other->beginTransaction();
            $other->statement('LOCK TABLE public.academic_years IN EXCLUSIVE MODE NOWAIT');

            $this->postJson($this->sectionsUri(1), $this->payload(1))->assertConflict()->assertExactJson($error);
            Exceptions::assertReported(fn (QueryException $exception): bool => $exception->getCode() === '55P03'
                && $exception->getSql() === 'LOCK TABLE public.academic_years, public.educational_stages, public.grade_levels IN ROW SHARE MODE NOWAIT');
            $other->rollBack();

            $year = $this->createYear();
            $other->beginTransaction();
            $other->statement('LOCK TABLE public.class_sections IN SHARE MODE NOWAIT');

            $this->patchJson($this->sectionsUri($year).'/1', ['name_ar' => 'مرفوض'])->assertConflict()->assertExactJson($error);
            Exceptions::assertReported(fn (QueryException $exception): bool => $exception->getCode() === '55P03'
                && $exception->getSql() === 'LOCK TABLE public.class_sections IN ROW EXCLUSIVE MODE NOWAIT');
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertDatabaseCount('class_sections', 0);
    }

    public function test_section_writes_leave_school_settings_and_rbac_unchanged_and_fixtures_roll_back(): void
    {
        $connection = DB::connection('pgsql');
        $outerLevel = $connection->transactionLevel();
        $this->assertTrue($outerLevel > 0);
        $protected = ['school_settings', 'users', 'roles', 'permissions', 'role_user', 'permission_role'];
        $tables = [...$protected, 'academic_years', 'educational_stages', 'grade_levels', 'class_sections'];
        $before = $this->rows(...$tables);
        $connection->beginTransaction();

        try {
            $year = $this->createYear();
            $grade = $this->createGrade($this->createStage());
            $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
            DB::table('school_settings')->insert([
                ['key' => 'academic.terms_count', 'value' => '2', 'type' => 'integer', 'group' => 'academic', 'is_system' => false],
                ['key' => 'security.rbac_upgrade.v6', 'value' => '{"target_version":6}', 'type' => 'json', 'group' => 'security', 'is_system' => true],
            ]);
            $protectedBefore = $this->rows(...$protected);
            $path = $this->sectionsUri($year);
            $section = $this->postJson($path, $this->payload($grade))->assertCreated()->json('data.id');
            $this->patchJson($path.'/'.$section, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
            $this->patchJson($path.'/'.$section, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
            $this->assertDatabaseCount('class_sections', 1);
            $this->assertSame($protectedBefore, $this->rows(...$protected));
        } finally {
            $connection->rollBack($outerLevel);
        }

        $this->assertSame($before, $this->rows(...$tables));
    }

    private function sectionsUri(int $year): string
    {
        return "/api/academic/years/{$year}/sections";
    }

    private function payload(int $grade, array $attributes = []): array
    {
        return ['grade_level_id' => $grade, 'section_code' => 'A', 'name_ar' => 'الشعبة أ', ...$attributes];
    }

    private function createYear(int $year = 2026, bool $locked = false): int
    {
        $next = $year + 1;

        return DB::table('academic_years')->insertGetId([
            'name' => "{$year}/{$next}", 'start_date' => "{$year}-09-01", 'end_date' => "{$next}-06-30", 'is_locked' => $locked,
        ]);
    }

    private function createStage(string $code = 'primary', bool $active = true): int
    {
        return DB::table('educational_stages')->insertGetId([
            'code' => $code, 'name_ar' => 'مرحلة', 'display_order' => 1, 'is_active' => $active,
        ]);
    }

    private function createGrade(int $stage, array $attributes = []): int
    {
        return DB::table('grade_levels')->insertGetId([
            'educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'الأول', 'level_order' => 1, ...$attributes,
        ]);
    }

    private function createSection(int $year, int $grade, array $attributes = []): int
    {
        return DB::table('class_sections')->insertGetId([
            'academic_year_id' => $year, 'updated_at' => '2025-01-01 00:00:00+00', ...$this->payload($grade, $attributes),
        ]);
    }

    private function sectionRow(int $id): object
    {
        return DB::table('class_sections')->find($id);
    }

    private function createStudent(): int
    {
        return DB::table('students')->insertGetId(['student_number' => (string) Str::uuid(), 'name_ar' => 'طالب']);
    }

    private function createEnrollment(int $year, int $grade, int $section, string $status = 'active', ?int $student = null, string $date = '2026-09-01'): int
    {
        return DB::table('student_enrollments')->insertGetId([
            'student_id' => $student ?? $this->createStudent(), 'academic_year_id' => $year, 'grade_level_id' => $grade,
            'class_section_id' => $section, 'status' => $status, 'enrollment_type' => 'regular', 'enrollment_date' => $date,
        ]);
    }

    private function createTeacherAssignment(int $year, int $grade, int $section, bool $active): void
    {
        $subject = DB::table('subjects')->insertGetId(['code' => 'subject', 'name_ar' => 'مادة']);
        $teacher = DB::table('teachers')->insertGetId(['employee_number' => 'employee', 'name_ar' => 'معلم']);
        DB::table('curriculum_subjects')->insert(['academic_year_id' => $year, 'grade_level_id' => $grade, 'subject_id' => $subject]);
        $start = (string) DB::table('academic_years')->where('id', $year)->value('start_date');
        DB::table('teacher_class_assignments')->insert([
            'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $section, 'subject_id' => $subject,
            'teacher_id' => $teacher, 'start_date' => $start, 'end_date' => date('Y-m-d', strtotime($start.' +90 days')), 'is_active' => $active,
        ]);
    }

    private function rows(string ...$tables): array
    {
        $rows = [];
        foreach ($tables as $table) {
            $rows[$table] = DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all();
            sort($rows[$table]);
        }

        return $rows;
    }

    private function recordSectionUpdates(array &$writes): void
    {
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (str_starts_with($sql, 'update "public"."class_sections"')) {
                $writes[] = $sql;
            }
        });
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'section-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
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
