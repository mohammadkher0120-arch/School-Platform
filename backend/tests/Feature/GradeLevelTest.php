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

class GradeLevelTest extends TestCase
{
    use DatabaseTransactions;

    private const VIEW = 'academic.grades.view';

    private const MANAGE = 'academic.grades.manage';

    private const PASSWORD = 'grade-level-fixture-password';

    public function test_guests_receive_json_401_for_all_grade_endpoints(): void
    {
        $this->enforceCsrf();
        $path = $this->gradesUri(1);

        $this->get($path)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->get($path.'/1')->assertUnauthorized();
        $this->postJson($path, $this->payload())->assertUnauthorized();
        $this->patchJson($path.'/1', ['is_active' => false])->assertUnauthorized();
        $this->assertDatabaseCount('grade_levels', 0);
    }

    public function test_school_admin_without_grants_cannot_read_or_write_grades(): void
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]);
        $user->roles()->attach($role);
        $this->actingAs($user, 'web');
        $this->enforceCsrf();
        $path = $this->gradesUri(1);

        $this->get($path)->assertForbidden()->assertJsonStructure(['message']);
        $this->get($path.'/1')->assertForbidden();
        $this->postJson($path, $this->payload())->assertForbidden();
        $this->patchJson($path.'/1', ['is_active' => false])->assertForbidden();
        $this->assertDatabaseCount('grade_levels', 0);
    }

    public function test_view_and_manage_permissions_are_independent(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $path = $this->gradesUri($stage);
        $payload = $this->payload(['code' => 'G-2', 'level_order' => 2]);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson($path)->assertOk();
        $this->getJson($path.'/'.$grade)->assertOk();
        $this->postJson($path, $payload)->assertForbidden();
        $this->patchJson($path.'/'.$grade, ['name_ar' => 'مرفوض'])->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->getJson($path)->assertForbidden();
        $this->getJson($path.'/'.$grade)->assertForbidden();
        $this->postJson($path, $payload)->assertCreated();
        $this->patchJson($path.'/'.$grade, ['name_ar' => 'اسم جديد'])->assertOk();
    }

    public function test_authenticated_grade_writes_require_valid_csrf_tokens(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $before = $this->gradeRow($grade);
        $path = $this->gradesUri($stage);
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $sessionId);

        $payload = $this->payload(['code' => 'G-2', 'level_order' => 2]);
        $this->postJson($path, $payload)->assertStatus(419)->assertJsonPath('message', 'CSRF token mismatch.');
        $this->patchJson($path.'/'.$grade, ['is_active' => false], ['X-CSRF-TOKEN' => 'invalid'])->assertStatus(419);
        $this->assertDatabaseCount('grade_levels', 1);
        $this->assertEquals($before, $this->gradeRow($grade));

        $session->flush();
        Auth::forgetGuards();
        $headers = ['X-CSRF-TOKEN' => $token];
        $this->postJson($path, $payload, $headers)->assertCreated();
        $this->patchJson($path.'/'.$grade, ['is_active' => false], $headers)->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_an_existing_stage_without_grades_returns_an_empty_list(): void
    {
        $stage = $this->createStage();
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web')->get($this->gradesUri($stage))
            ->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
    }

    public function test_list_and_detail_are_scoped_ordered_and_readable_under_an_inactive_stage(): void
    {
        $stage = $this->createStage(active: false);
        $other = $this->createStage('middle');
        $second = $this->createGrade($stage, ['code' => 'G-2', 'name_ar' => 'الثاني', 'name_en' => 'Second', 'level_order' => 2]);
        $first = $this->createGrade($stage, ['is_active' => false]);
        $this->createGrade($other);
        $path = $this->gradesUri($stage);
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');

        $firstData = [
            'id' => $first, 'educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'الأول',
            'name_en' => null, 'level_order' => 1, 'is_active' => false,
        ];
        $secondData = [
            'id' => $second, 'educational_stage_id' => $stage, 'code' => 'G-2', 'name_ar' => 'الثاني',
            'name_en' => 'Second', 'level_order' => 2, 'is_active' => true,
        ];
        $this->getJson($path)->assertOk()->assertExactJson(['data' => [$firstData, $secondData], 'meta' => ['next_after_id' => null]]);
        $this->getJson($path.'/'.$first)->assertOk()->assertExactJson(['data' => $firstData]);
    }

    public function test_missing_and_mismatched_stage_or_grade_ids_return_json_404(): void
    {
        config(['app.debug' => false]);
        $stage = $this->createStage();
        $other = $this->createStage('middle');
        $grade = $this->createGrade($other);
        $before = $this->gradeRow($grade);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');

        $missing = $this->gradesUri(PHP_INT_MAX);
        $missingStage = ['message' => 'The educational stage was not found.'];
        $this->get($missing)->assertNotFound()->assertExactJson($missingStage);
        $this->getJson($missing.'/'.$grade)->assertNotFound()->assertExactJson($missingStage);
        $this->postJson($missing, $this->payload())->assertNotFound()->assertExactJson($missingStage);
        $this->patchJson($missing.'/'.$grade, ['is_active' => false])->assertNotFound()->assertExactJson($missingStage);
        $this->getJson('/api/academic/stages/9223372036854775808/grades')->assertNotFound()->assertExactJson($missingStage);

        $missingGrade = ['message' => 'The grade level was not found in this educational stage.'];
        foreach ([(string) $grade, (string) PHP_INT_MAX, '0', '9223372036854775808'] as $id) {
            $path = $this->gradesUri($stage).'/'.$id;
            $this->get($path)->assertNotFound()->assertExactJson($missingGrade);
            $this->patchJson($path, ['is_active' => false])->assertNotFound()->assertExactJson($missingGrade);
        }
        $this->assertEquals($before, $this->gradeRow($grade));
    }

    public function test_creation_trims_input_preserves_code_case_and_creates_no_other_academic_records(): void
    {
        $stage = $this->createStage();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $response = $this->postJson($this->gradesUri($stage), $this->payload([
            'code' => ' Gr-A ', 'name_ar' => ' الصف الأول ', 'name_en' => '   ', 'level_order' => 32767,
        ]))->assertCreated();
        $id = $response->json('data.id');
        $this->assertIsInt($id);
        $data = [
            'id' => $id, 'educational_stage_id' => $stage, 'code' => 'Gr-A', 'name_ar' => 'الصف الأول',
            'name_en' => null, 'level_order' => 32767, 'is_active' => true,
        ];
        $response->assertExactJson(['data' => $data]);
        $this->assertDatabaseHas('grade_levels', $data);
        $this->assertDatabaseCount('grade_levels', 1);
        $this->assertDatabaseCount('educational_stages', 1);
        foreach (['academic_years', 'class_sections', 'curriculum_subjects', 'student_enrollments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_inactive_stages_reject_creation_and_explicit_activation_but_allow_metadata_and_deactivation(): void
    {
        config(['app.debug' => false]);
        $stage = $this->createStage(active: false);
        $active = $this->createGrade($stage);
        $inactive = $this->createGrade($stage, ['code' => 'G-2', 'level_order' => 2, 'is_active' => false]);
        $path = $this->gradesUri($stage);
        $before = $this->rows('educational_stages', 'grade_levels');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $error = ['message' => 'The educational stage is inactive.'];

        $this->postJson($path, $this->payload(['code' => 'G-3', 'level_order' => 3]))->assertConflict()->assertExactJson($error);
        foreach ([$active, $inactive] as $grade) {
            $this->patchJson($path.'/'.$grade, ['is_active' => true])->assertConflict()->assertExactJson($error);
        }
        $this->assertSame($before, $this->rows('educational_stages', 'grade_levels'));

        $this->patchJson($path.'/'.$active, ['name_ar' => ' اسم جديد ', 'level_order' => 3])
            ->assertOk()->assertJsonPath('data.name_ar', 'اسم جديد')->assertJsonPath('data.level_order', 3)
            ->assertJsonPath('data.is_active', true);
        $this->patchJson($path.'/'.$active, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertSame($before['educational_stages'], $this->rows('educational_stages')['educational_stages']);
    }

    public function test_legacy_stages_allow_reading_grades_but_reject_writes(): void
    {
        config(['app.debug' => false]);
        $stage = $this->createStage('Primary');
        $grade = $this->createGrade($stage);
        $path = $this->gradesUri($stage);
        $before = $this->rows('educational_stages', 'grade_levels');
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $error = ['message' => 'Grade levels cannot be written under an educational stage with an unmapped legacy code.'];

        $this->getJson($path)->assertOk()->assertJsonPath('data.0.id', $grade);
        $this->getJson($path.'/'.$grade)->assertOk()->assertJsonPath('data.educational_stage_id', $stage);
        $this->postJson($path, $this->payload(['code' => 'G-2', 'level_order' => 2]))->assertConflict()->assertExactJson($error);
        $this->patchJson($path.'/'.$grade, ['name_ar' => 'مرفوض'])->assertConflict()->assertExactJson($error);

        $this->assertSame($before, $this->rows('educational_stages', 'grade_levels'));
    }

    public function test_code_and_order_conflicts_are_sanitized_and_scoped_to_the_parent_stage(): void
    {
        config(['app.debug' => true]);
        $stage = $this->createStage();
        $other = $this->createStage('middle');
        $taken = $this->createGrade($stage, ['is_active' => false]);
        $second = $this->createGrade($stage, ['code' => 'G-2', 'level_order' => 2]);
        $before = $this->rows('grade_levels');
        $path = $this->gradesUri($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $codeConflict = ['message' => 'A grade level with that code already exists in this educational stage.'];
        $orderConflict = ['message' => 'A grade level with that order already exists in this educational stage.'];

        $this->postJson($path, $this->payload(['code' => ' G-1 ', 'level_order' => 3]))
            ->assertConflict()->assertExactJson($codeConflict);
        $this->postJson($path, $this->payload(['code' => 'G-3']))->assertConflict()->assertExactJson($orderConflict);
        $this->patchJson($path.'/'.$second, ['level_order' => 1, 'name_ar' => 'مرفوض'])
            ->assertConflict()->assertExactJson($orderConflict);
        $this->assertSame($before, $this->rows('grade_levels'));
        $this->assertFalse($this->gradeRow($taken)->is_active);

        $this->postJson($this->gradesUri($other), $this->payload())->assertCreated()
            ->assertJsonPath('data.educational_stage_id', $other)->assertJsonPath('data.code', 'G-1')->assertJsonPath('data.level_order', 1);
        $this->assertDatabaseCount('grade_levels', 3);
    }

    public function test_codes_and_names_are_strict_nonblank_strings_with_character_limits(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $before = $this->gradeRow($grade);
        $path = $this->gradesUri($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach (['code', 'name_ar', 'level_order'] as $field) {
            $payload = $this->payload();
            unset($payload[$field]);
            $this->postJson($path, $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        foreach (['   ', "\u{00A0}", str_repeat('أ', 51), "G\0", 42, null] as $code) {
            $this->postJson($path, $this->payload(['code' => $code]))->assertUnprocessable()->assertJsonValidationErrors('code');
        }
        foreach ([
            ['name_ar', '   '], ['name_ar', str_repeat('أ', 101)], ['name_ar', null], ['name_ar', 1], ['name_ar', "أ\0"],
            ['name_en', str_repeat('a', 101)], ['name_en', ['English']], ['name_en', "a\0"],
        ] as [$field, $value]) {
            $this->postJson($path, $this->payload([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->patchJson($path.'/'.$grade, [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertEquals($before, $this->gradeRow($grade));
        $code = str_repeat('أ', 50);
        $name = str_repeat('أ', 100);
        $this->postJson($path, $this->payload(['code' => ' '.$code.' ', 'name_ar' => $name, 'name_en' => null, 'level_order' => 2]))
            ->assertCreated()->assertJsonPath('data.code', $code)->assertJsonPath('data.name_ar', $name)->assertJsonPath('data.name_en', null);
    }

    public function test_level_order_and_activation_require_strict_json_types(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $before = $this->gradeRow($grade);
        $path = $this->gradesUri($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $headers = ['CONTENT_TYPE' => 'application/json'];

        foreach ([0, -1, 32768, '1', 1.0, 1.5, true, null] as $order) {
            $options = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION;
            $this->call('POST', $path, [], [], [], $headers, json_encode($this->payload(['level_order' => $order]), $options))
                ->assertUnprocessable()->assertJsonValidationErrors('level_order');
            $this->call('PATCH', $path.'/'.$grade, [], [], [], $headers, json_encode(['level_order' => $order], $options))
                ->assertUnprocessable()->assertJsonValidationErrors('level_order');
        }
        foreach ([1, 0, 'true', 'false', null, []] as $active) {
            $this->patchJson($path.'/'.$grade, ['is_active' => $active])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        }
        $this->assertEquals($before, $this->gradeRow($grade));
        $this->assertDatabaseCount('grade_levels', 1);
    }

    public function test_write_allowlists_reject_system_fields_and_preserve_immutable_identifiers(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $before = $this->gradeRow($grade);
        $path = $this->gradesUri($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach (['id', 'educational_stage_id', 'academic_year_id', 'created_at', 'updated_at', 'unexpected'] as $field) {
            $this->postJson($path, $this->payload([$field => 1]))->assertUnprocessable()->assertJsonValidationErrors('payload');
            $this->patchJson($path.'/'.$grade, ['name_ar' => 'مرفوض', $field => 1])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->postJson($path, $this->payload(['is_active' => false]))->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson($path.'/'.$grade, ['code' => 'G-2'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertEquals($before, $this->gradeRow($grade));
        $this->assertDatabaseCount('grade_levels', 1);
    }

    public function test_writes_require_a_nonempty_json_object_and_no_query_parameters(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $path = $this->gradesUri($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $headers = ['CONTENT_TYPE' => 'application/json'];

        $this->post($path, $this->payload())->assertStatus(415);
        $this->patch($path.'/'.$grade, ['name_ar' => 'مرفوض'])->assertStatus(415);
        $this->call('POST', $path, [], [], [], $headers, '{"code":')->assertUnprocessable()->assertJsonValidationErrors('payload');
        foreach (['{}', '[]', 'null'] as $body) {
            $this->call('PATCH', $path.'/'.$grade, [], [], [], $headers, $body)->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->patchJson($path.'/'.$grade.'?is_active=false', ['name_ar' => 'مرفوض'])
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
    }

    public function test_partial_updates_preserve_omitted_fields_and_can_clear_the_english_name(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage, ['name_en' => 'First']);
        $path = $this->gradesUri($stage).'/'.$grade;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($path, ['name_ar' => ' اسم جديد ', 'level_order' => 3])->assertOk()->assertExactJson(['data' => [
            'id' => $grade, 'educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'اسم جديد',
            'name_en' => 'First', 'level_order' => 3, 'is_active' => true,
        ]]);
        $this->patchJson($path, ['name_en' => '   '])->assertOk()->assertJsonPath('data.name_en', null);
        $this->assertDatabaseHas('grade_levels', ['id' => $grade, 'name_ar' => 'اسم جديد', 'name_en' => null, 'level_order' => 3]);
    }

    public function test_identical_effective_updates_do_not_write_or_change_timestamps(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $before = $this->gradeRow($grade);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $writes = [];
        $this->recordGradeUpdates($writes);

        $this->patchJson($this->gradesUri($stage).'/'.$grade, [
            'name_ar' => ' الأول ', 'name_en' => ' ', 'level_order' => 1, 'is_active' => true,
        ])->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertSame([], $writes);
        $this->assertEquals($before, $this->gradeRow($grade));
    }

    public function test_linked_sections_and_an_active_enrollment_in_another_grade_do_not_block_deactivation(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $other = $this->createGrade($stage, ['code' => 'G-2', 'level_order' => 2]);
        $year = $this->createYear(2026);
        $this->createSection($year, $grade);
        $otherSection = $this->createSection($year, $other);
        $this->createEnrollment($this->createStudent(), $year, $other, $otherSection, 'active', '2026-09-01');
        $tables = ['educational_stages', 'class_sections', 'student_enrollments'];
        $before = $this->rows(...$tables);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($this->gradesUri($stage).'/'.$grade, ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertFalse($this->gradeRow($grade)->is_active);
        $this->assertTrue($this->gradeRow($other)->is_active);
        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_an_active_enrollment_in_an_earlier_year_blocks_deactivation_and_other_edits(): void
    {
        config(['app.debug' => false]);
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $earlier = $this->createYear(2025);
        $current = $this->createYear(2026, current: true);
        $earlierSection = $this->createSection($earlier, $grade);
        $currentSection = $this->createSection($current, $grade);
        $student = $this->createStudent();
        $this->createEnrollment($student, $earlier, $grade, $earlierSection, 'active', '2025-09-01');
        $this->createEnrollment($student, $current, $grade, $currentSection, 'withdrawn', '2026-09-01');
        $tables = ['educational_stages', 'grade_levels', 'class_sections', 'student_enrollments', 'academic_years'];
        $before = $this->rows(...$tables);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($this->gradesUri($stage).'/'.$grade, ['is_active' => false, 'name_ar' => 'مرفوض'])
            ->assertConflict()->assertExactJson(['message' => 'The grade level has active student enrollments.']);

        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_grade_changes_preserve_sections_curriculum_assignments_enrollments_and_transfers(): void
    {
        $stage = $this->createStage();
        $grade = $this->createGrade($stage);
        $year = $this->createYear(2025);
        $from = $this->createSection($year, $grade);
        $to = $this->createSection($year, $grade, 'B');
        $student = $this->createStudent();
        $fromEnrollment = $this->createEnrollment($student, $year, $grade, $from, 'transferred', '2025-09-01');
        $toEnrollment = $this->createEnrollment($student, $year, $grade, $to, 'withdrawn', '2025-12-01');
        $operator = $this->userWithPermissions(self::MANAGE);
        $this->actingAs($operator, 'web');
        DB::table('student_section_transfers')->insert([
            'student_id' => $student, 'academic_year_id' => $year, 'from_enrollment_id' => $fromEnrollment,
            'to_enrollment_id' => $toEnrollment, 'from_class_section_id' => $from, 'to_class_section_id' => $to,
            'transfer_date' => '2025-12-01', 'transferred_by_user_id' => $operator->id,
        ]);
        $subject = DB::table('subjects')->insertGetId(['code' => 'subject', 'name_ar' => 'مادة']);
        $teacher = DB::table('teachers')->insertGetId(['employee_number' => 'employee', 'name_ar' => 'معلم']);
        DB::table('curriculum_subjects')->insert(['academic_year_id' => $year, 'grade_level_id' => $grade, 'subject_id' => $subject]);
        DB::table('teacher_class_assignments')->insert([
            'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $from,
            'subject_id' => $subject, 'teacher_id' => $teacher, 'start_date' => '2025-09-01',
        ]);
        $tables = ['educational_stages', 'class_sections', 'curriculum_subjects', 'teacher_class_assignments', 'student_enrollments', 'student_section_transfers'];
        $before = $this->rows(...$tables);
        $path = $this->gradesUri($stage).'/'.$grade;

        $this->patchJson($path, ['name_ar' => 'صف محدّث', 'level_order' => 2])
            ->assertOk()->assertJsonPath('data.level_order', 2);
        $this->patchJson($path, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_grade_reactivation_is_explicit_and_activation_flags_do_not_cascade(): void
    {
        $stage = $this->createStage();
        $active = $this->createGrade($stage);
        $inactive = $this->createGrade($stage, ['code' => 'G-2', 'level_order' => 2, 'is_active' => false]);
        $year = $this->createYear(2026);
        $this->createSection($year, $inactive, active: false);
        $grades = $this->rows('grade_levels');
        $sections = $this->rows('class_sections');
        $this->actingAs($this->userWithPermissions(self::MANAGE, 'academic.stages.manage'), 'web');
        $stagePath = '/api/academic/stages/'.$stage;

        $this->patchJson($stagePath, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertSame($grades, $this->rows('grade_levels'));
        $this->patchJson($stagePath, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
        $this->assertSame($grades, $this->rows('grade_levels'));

        $path = $this->gradesUri($stage).'/'.$inactive;
        $this->patchJson($path, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
        $reactivated = $this->gradeRow($inactive);
        $writes = [];
        $this->recordGradeUpdates($writes);
        $this->patchJson($path, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertTrue($this->gradeRow($active)->is_active);
        $this->assertEquals($reactivated, $this->gradeRow($inactive));
        $this->assertSame([], $writes);
        $this->assertSame($sections, $this->rows('class_sections'));
    }

    public function test_real_postgresql_stage_and_grade_table_lock_contention_returns_sanitized_conflicts(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $name = 'grade_level_contention';
        $config = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($config);
        config(["database.connections.{$name}" => $config, 'app.debug' => true]);
        Exceptions::fake();
        $other = DB::connection($name);
        $conflict = ['message' => 'The grade level conflicts with another change.'];

        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $name);
            $session = $other->selectOne('SELECT host(inet_server_addr()) AS host, current_schema() AS schema_name');
            $this->assertSame(DatabaseSafetyGuard::EXPECTED_HOST, $session->host);
            $this->assertSame('public', $session->schema_name);
            $other->beginTransaction();
            $other->statement('LOCK TABLE public.educational_stages IN EXCLUSIVE MODE NOWAIT');

            $this->postJson($this->gradesUri(1), $this->payload())->assertConflict()->assertExactJson($conflict);
            Exceptions::assertReported(fn (QueryException $error): bool => $error->getCode() === '55P03'
                && $error->getSql() === 'LOCK TABLE public.educational_stages IN ROW SHARE MODE NOWAIT');
            $other->rollBack();

            $stage = $this->createStage();
            $other->beginTransaction();
            $other->statement('LOCK TABLE public.grade_levels IN SHARE MODE NOWAIT');

            $this->patchJson($this->gradesUri($stage).'/1', ['is_active' => false])->assertConflict()->assertExactJson($conflict);
            Exceptions::assertReported(fn (QueryException $error): bool => $error->getCode() === '55P03'
                && $error->getSql() === 'LOCK TABLE public.grade_levels IN ROW EXCLUSIVE MODE NOWAIT');
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertDatabaseCount('grade_levels', 0);
    }

    public function test_grade_writes_leave_school_settings_and_rbac_unchanged(): void
    {
        $stage = $this->createStage();
        $path = $this->gradesUri($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        DB::table('school_settings')->insert([
            ['key' => 'academic.terms_count', 'value' => '2', 'type' => 'integer', 'group' => 'academic', 'is_system' => false],
            ['key' => 'security.rbac_upgrade.v5', 'value' => '{"target_version":5}', 'type' => 'json', 'group' => 'security', 'is_system' => true],
        ]);
        $tables = ['school_settings', 'users', 'roles', 'permissions', 'role_user', 'permission_role'];
        $before = $this->rows(...$tables);

        $grade = $this->postJson($path, $this->payload())->assertCreated()->json('data.id');
        $this->patchJson($path.'/'.$grade, ['is_active' => false])->assertOk();
        $this->patchJson($path.'/'.$grade, ['is_active' => true])->assertOk();

        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_grade_writes_and_their_related_fixtures_roll_back(): void
    {
        $connection = DB::connection('pgsql');
        $outerLevel = $connection->transactionLevel();
        $this->assertTrue($outerLevel > 0);
        $tables = [
            'educational_stages', 'grade_levels', 'academic_years', 'class_sections', 'students',
            'student_enrollments', 'users', 'roles', 'permissions', 'role_user', 'permission_role',
        ];
        $before = $this->rows(...$tables);
        $connection->beginTransaction();

        try {
            $stage = $this->createStage();
            $path = $this->gradesUri($stage);
            $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
            $grade = $this->postJson($path, $this->payload())->assertCreated()->json('data.id');
            $year = $this->createYear(2026);
            $section = $this->createSection($year, $grade);
            $this->createEnrollment($this->createStudent(), $year, $grade, $section, 'withdrawn', '2026-09-01');
            $this->patchJson($path.'/'.$grade, ['is_active' => false])->assertOk();
            $this->assertDatabaseCount('student_enrollments', 1);
        } finally {
            $connection->rollBack($outerLevel);
        }

        $this->assertSame($before, $this->rows(...$tables));
    }

    private function gradesUri(int $stage): string
    {
        return "/api/academic/stages/{$stage}/grades";
    }

    private function payload(array $attributes = []): array
    {
        return ['code' => 'G-1', 'name_ar' => 'الأول', 'level_order' => 1, ...$attributes];
    }

    private function createStage(string $code = 'primary', bool $active = true): int
    {
        return DB::table('educational_stages')->insertGetId([
            'code' => $code, 'name_ar' => 'مرحلة', 'display_order' => 1, 'is_active' => $active,
        ]);
    }

    private function createGrade(int $stage, array $attributes = []): int
    {
        return DB::table('grade_levels')->insertGetId($this->payload([
            'educational_stage_id' => $stage, 'updated_at' => '2025-01-01 00:00:00+00', ...$attributes,
        ]));
    }

    private function gradeRow(int $id): object
    {
        return DB::table('grade_levels')->find($id);
    }

    private function createYear(int $year, bool $current = false): int
    {
        $next = $year + 1;

        return DB::table('academic_years')->insertGetId([
            'name' => "{$year}/{$next}", 'start_date' => "{$year}-09-01", 'end_date' => "{$next}-06-30", 'is_current' => $current,
        ]);
    }

    private function createSection(int $year, int $grade, string $code = 'A', bool $active = true): int
    {
        return DB::table('class_sections')->insertGetId([
            'academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => $code, 'name_ar' => 'شعبة', 'is_active' => $active,
        ]);
    }

    private function createStudent(): int
    {
        return DB::table('students')->insertGetId(['student_number' => 'grade-fixture', 'name_ar' => 'طالب']);
    }

    private function createEnrollment(int $student, int $year, int $grade, int $section, string $status, string $date): int
    {
        return DB::table('student_enrollments')->insertGetId([
            'student_id' => $student, 'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $section,
            'status' => $status, 'enrollment_type' => 'regular', 'enrollment_date' => $date,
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

    private function recordGradeUpdates(array &$writes): void
    {
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (str_starts_with($sql, 'update "public"."grade_levels"')) {
                $writes[] = $sql;
            }
        });
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'grade-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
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
