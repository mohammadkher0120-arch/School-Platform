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

class EducationalStageTest extends TestCase
{
    use DatabaseTransactions;

    private const URI = '/api/academic/stages';

    private const VIEW = 'academic.stages.view';

    private const MANAGE = 'academic.stages.manage';

    private const PASSWORD = 'educational-stage-fixture-password';

    public function test_guests_receive_json_401_for_all_endpoints(): void
    {
        $this->enforceCsrf();

        $this->get(self::URI)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->get(self::URI.'/1')->assertUnauthorized();
        $this->postJson(self::URI, $this->payload())->assertUnauthorized();
        $this->patchJson(self::URI.'/1', ['is_active' => false])->assertUnauthorized();
        $this->assertDatabaseCount('educational_stages', 0);
    }

    public function test_school_admin_without_grants_has_no_access(): void
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]);
        $user->roles()->attach($role);
        $this->actingAs($user, 'web');
        $this->enforceCsrf();

        $this->get(self::URI)->assertForbidden()->assertJsonStructure(['message']);
        $this->get(self::URI.'/1')->assertForbidden();
        $this->postJson(self::URI, $this->payload())->assertForbidden();
        $this->patchJson(self::URI.'/1', ['is_active' => false])->assertForbidden();
        $this->assertDatabaseCount('educational_stages', 0);
    }

    public function test_view_and_manage_permissions_are_independent(): void
    {
        $stage = $this->createStage();
        $path = self::URI.'/'.$stage;

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson(self::URI)->assertOk();
        $this->getJson($path)->assertOk();
        $this->postJson(self::URI, $this->payload(['code' => 'middle']))->assertForbidden();
        $this->patchJson($path, ['name_ar' => 'مرفوض'])->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->getJson(self::URI)->assertForbidden();
        $this->getJson($path)->assertForbidden();
        $this->postJson(self::URI, $this->payload(['code' => 'middle']))->assertCreated();
        $this->patchJson($path, ['name_ar' => 'اسم جديد'])->assertOk();
    }

    public function test_authenticated_session_writes_require_valid_csrf_tokens(): void
    {
        $stage = $this->createStage();
        $path = self::URI.'/'.$stage;
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $sessionId);
        $before = $this->stageRow($stage);

        $payload = $this->payload(['code' => 'middle']);
        $this->postJson(self::URI, $payload)->assertStatus(419)->assertJsonPath('message', 'CSRF token mismatch.');
        $this->patchJson($path, ['is_active' => false], ['X-CSRF-TOKEN' => 'invalid'])->assertStatus(419);
        $this->assertDatabaseCount('educational_stages', 1);
        $this->assertEquals($before, $this->stageRow($stage));

        $session->flush();
        Auth::forgetGuards();
        $headers = ['X-CSRF-TOKEN' => $token];
        $this->postJson(self::URI, $payload, $headers)->assertCreated();
        $this->patchJson($path, ['is_active' => false], $headers)->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_an_empty_list_returns_an_empty_data_array(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web')->get(self::URI)
            ->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
    }

    public function test_list_includes_inactive_stages_in_order_and_detail_exposes_only_contract_fields(): void
    {
        $middle = $this->createStage(['code' => 'middle', 'display_order' => 2, 'is_active' => false]);
        $secondary = $this->createStage(['code' => 'secondary', 'display_order' => 1]);
        $primary = $this->createStage(['display_order' => 2, 'name_en' => 'Primary']);
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');

        $this->getJson(self::URI)->assertOk()->assertExactJson(['data' => [
            ['id' => $secondary, 'code' => 'secondary', 'name_ar' => 'الابتدائية', 'name_en' => null, 'display_order' => 1, 'is_active' => true],
            ['id' => $middle, 'code' => 'middle', 'name_ar' => 'الابتدائية', 'name_en' => null, 'display_order' => 2, 'is_active' => false],
            ['id' => $primary, 'code' => 'primary', 'name_ar' => 'الابتدائية', 'name_en' => 'Primary', 'display_order' => 2, 'is_active' => true],
        ], 'meta' => ['next_after_id' => null]]);
        $this->getJson(self::URI.'/'.$middle)->assertOk()->assertExactJson(['data' => [
            'id' => $middle, 'code' => 'middle', 'name_ar' => 'الابتدائية', 'name_en' => null, 'display_order' => 2, 'is_active' => false,
        ]]);
    }

    public function test_missing_or_out_of_range_stage_ids_return_json_404(): void
    {
        config(['app.debug' => false]);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $error = ['message' => 'The educational stage was not found.'];
        foreach (['1', '0', '9223372036854775808'] as $id) {
            $this->get(self::URI.'/'.$id)->assertNotFound()->assertExactJson($error);
            $this->patchJson(self::URI.'/'.$id, ['name_ar' => 'مرفوض'])->assertNotFound()->assertExactJson($error);
        }
    }

    public function test_creation_accepts_the_three_approved_codes_and_creates_no_related_records(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach ([
            ['primary', 'الابتدائية', null, 1],
            ['middle', 'المتوسطة', 'Middle', 2],
            ['secondary', 'الثانوية', null, 32767],
        ] as [$code, $nameAr, $nameEn, $order]) {
            $payload = ['code' => $code, 'name_ar' => ' '.$nameAr.' ', 'display_order' => $order];
            if ($code !== 'primary') {
                $payload['name_en'] = ' '.$nameEn.' ';
            }
            $response = $this->postJson(self::URI, $payload)->assertCreated();
            $id = $response->json('data.id');
            $this->assertIsInt($id);
            $response->assertExactJson(['data' => [
                'id' => $id, 'code' => $code, 'name_ar' => $nameAr, 'name_en' => $nameEn,
                'display_order' => $order, 'is_active' => true,
            ]]);
            $this->assertDatabaseHas('educational_stages', [
                'id' => $id, 'code' => $code, 'name_ar' => $nameAr, 'name_en' => $nameEn,
                'display_order' => $order, 'is_active' => true,
            ]);
        }
        $this->assertDatabaseCount('educational_stages', 3);
        foreach (['grade_levels', 'class_sections', 'academic_years', 'curriculum_subjects', 'student_enrollments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_creation_rejects_unapproved_codes_and_requires_all_mandatory_fields(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach (['primary ', 'Primary', 'high', '', 1, true, null, ['primary']] as $code) {
            $this->postJson(self::URI, $this->payload(['code' => $code]))
                ->assertUnprocessable()->assertJsonValidationErrors('code');
        }
        foreach (['code', 'name_ar', 'display_order'] as $field) {
            $payload = $this->payload();
            unset($payload[$field]);
            $this->postJson(self::URI, $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('educational_stages', 0);
    }

    public function test_active_and_inactive_duplicate_codes_conflict_without_reactivation(): void
    {
        $stage = $this->createStage();
        $path = self::URI.'/'.$stage;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $conflict = ['message' => 'An educational stage with that code already exists.'];

        $original = $this->stageRow($stage);
        $this->postJson(self::URI, $this->payload())->assertConflict()->assertExactJson($conflict);
        $this->assertEquals($original, $this->stageRow($stage));

        $this->patchJson($path, ['is_active' => false])->assertOk();
        $inactive = $this->stageRow($stage);
        $this->postJson(self::URI, $this->payload())->assertConflict()->assertExactJson($conflict);
        $this->assertEquals($inactive, $this->stageRow($stage));
        $this->assertFalse($inactive->is_active);
        $this->postJson(self::URI, $this->payload(['code' => 'middle']))->assertCreated();
        $this->assertDatabaseCount('educational_stages', 2);
    }

    public function test_unmapped_legacy_code_blocks_creation_and_remains_readable_and_unchanged(): void
    {
        config(['app.debug' => false]);
        $legacy = $this->createStage(['code' => 'Primary']);
        $before = $this->stageRow($legacy);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');

        $this->getJson(self::URI.'/'.$legacy)->assertOk()->assertJsonPath('data.code', 'Primary');
        $this->postJson(self::URI, $this->payload())->assertConflict()
            ->assertExactJson(['message' => 'Existing legacy stage codes must be resolved before creating a stage.']);
        $this->patchJson(self::URI.'/'.$legacy, ['is_active' => false])->assertConflict()
            ->assertExactJson(['message' => 'An educational stage with an unmapped legacy code cannot be changed.']);
        $this->assertEquals($before, $this->stageRow($legacy));
        $this->assertDatabaseCount('educational_stages', 1);
    }

    public function test_names_must_be_strings_within_the_character_limit_and_arabic_must_be_nonblank(): void
    {
        $stage = $this->createStage();
        $path = self::URI.'/'.$stage;
        $before = $this->stageRow($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach ([
            ['name_ar', '   '], ['name_ar', "\u{00A0}"], ['name_ar', str_repeat('أ', 101)],
            ['name_ar', null], ['name_ar', 1], ['name_ar', "أ\0"],
            ['name_en', str_repeat('a', 101)], ['name_en', false], ['name_en', ['English']], ['name_en', "a\0"],
        ] as [$field, $value]) {
            $this->postJson(self::URI, $this->payload(['code' => 'middle', $field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->patchJson($path, [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertEquals($before, $this->stageRow($stage));
        $limit = str_repeat('أ', 100);
        $this->patchJson($path, ['name_ar' => ' '.$limit.' ', 'name_en' => null])
            ->assertOk()->assertJsonPath('data.name_ar', $limit)->assertJsonPath('data.name_en', null);
    }

    public function test_display_order_and_activation_use_strict_json_types(): void
    {
        $stage = $this->createStage();
        $path = self::URI.'/'.$stage;
        $before = $this->stageRow($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $headers = ['CONTENT_TYPE' => 'application/json'];

        foreach ([0, -1, 32768, '1', 1.0, 1.5, true, null] as $order) {
            $options = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION;
            $create = json_encode($this->payload(['code' => 'middle', 'display_order' => $order]), $options);
            $update = json_encode(['display_order' => $order], $options);
            $this->call('POST', self::URI, [], [], [], $headers, $create)
                ->assertUnprocessable()->assertJsonValidationErrors('display_order');
            $this->call('PATCH', $path, [], [], [], $headers, $update)
                ->assertUnprocessable()->assertJsonValidationErrors('display_order');
        }
        foreach ([1, 0, 'true', 'false', null, []] as $active) {
            $this->patchJson($path, ['is_active' => $active])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        }
        $this->assertEquals($before, $this->stageRow($stage));
        $this->assertDatabaseCount('educational_stages', 1);
    }

    public function test_write_allowlists_reject_system_fields_and_stage_code_changes(): void
    {
        $stage = $this->createStage();
        $path = self::URI.'/'.$stage;
        $before = $this->stageRow($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach (['id', 'created_at', 'updated_at', 'grade_levels', 'unexpected'] as $field) {
            $this->postJson(self::URI, $this->payload([$field => 1]))->assertUnprocessable()->assertJsonValidationErrors('payload');
            $this->patchJson($path, ['name_ar' => 'مرفوض', $field => 1])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->postJson(self::URI, $this->payload(['is_active' => false]))->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson($path, ['code' => 'middle'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertEquals($before, $this->stageRow($stage));
        $this->assertDatabaseCount('educational_stages', 1);
    }

    public function test_writes_require_a_nonempty_json_object_and_reject_query_fields(): void
    {
        $stage = $this->createStage();
        $path = self::URI.'/'.$stage;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $headers = ['CONTENT_TYPE' => 'application/json'];

        $this->post(self::URI, $this->payload())->assertStatus(415)->assertJsonStructure(['message']);
        $this->patch($path, ['name_ar' => 'مرفوض'])->assertStatus(415);
        $this->call('POST', self::URI, [], [], [], $headers, '{"code":')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        foreach (['{}', '[]', 'null'] as $body) {
            $this->call('PATCH', $path, [], [], [], $headers, $body)->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->patchJson($path.'?is_active=false', ['name_ar' => 'مرفوض'])
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
    }

    public function test_partial_update_preserves_omitted_fields_and_can_clear_the_english_name(): void
    {
        $stage = $this->createStage(['name_en' => 'Primary']);
        $path = self::URI.'/'.$stage;
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson($path, ['name_ar' => ' اسم جديد ', 'display_order' => 3])->assertOk()->assertExactJson(['data' => [
            'id' => $stage, 'code' => 'primary', 'name_ar' => 'اسم جديد', 'name_en' => 'Primary', 'display_order' => 3, 'is_active' => true,
        ]]);
        $this->patchJson($path, ['name_en' => '   '])->assertOk()->assertJsonPath('data.name_en', null);
        $this->assertDatabaseHas('educational_stages', ['id' => $stage, 'name_ar' => 'اسم جديد', 'name_en' => null, 'display_order' => 3]);
    }

    public function test_identical_effective_update_preserves_timestamps_without_writing(): void
    {
        $stage = $this->createStage();
        $before = $this->stageRow($stage);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $writes = [];
        $this->recordStageUpdates($writes);

        $this->patchJson(self::URI.'/'.$stage, [
            'name_ar' => ' الابتدائية ', 'name_en' => ' ', 'display_order' => 1, 'is_active' => true,
        ])->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertSame([], $writes);
        $this->assertEquals($before, $this->stageRow($stage));
    }

    public function test_deactivation_only_changes_the_stage_when_it_has_no_enrollments(): void
    {
        $stage = $this->createStage();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        $this->patchJson(self::URI.'/'.$stage, ['is_active' => false])->assertOk()->assertExactJson(['data' => [
            'id' => $stage, 'code' => 'primary', 'name_ar' => 'الابتدائية', 'name_en' => null, 'display_order' => 1, 'is_active' => false,
        ]]);
        $this->assertFalse($this->stageRow($stage)->is_active);
    }

    public function test_linked_grades_and_sections_without_active_enrollments_do_not_block_deactivation(): void
    {
        $stage = $this->createStage();
        $otherStage = $this->createStage(['code' => 'middle']);
        $year = $this->createYear(2026);
        $grade = $this->createGrade($stage);
        $this->createSection($year, $grade);
        $otherGrade = $this->createGrade($otherStage);
        $otherSection = $this->createSection($year, $otherGrade);
        $this->createEnrollment($this->createStudent(), $year, $otherGrade, $otherSection, 'active', '2026-09-01');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $before = $this->rows('grade_levels', 'class_sections', 'student_enrollments');

        $this->patchJson(self::URI.'/'.$stage, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertSame($before, $this->rows('grade_levels', 'class_sections', 'student_enrollments'));
        $this->assertTrue($this->stageRow($otherStage)->is_active);
    }

    public function test_active_enrollment_in_an_earlier_year_blocks_deactivation_and_other_edits_in_the_same_request(): void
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
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $tables = ['educational_stages', 'student_enrollments', 'grade_levels', 'class_sections', 'academic_years'];
        $before = $this->rows(...$tables);

        $this->patchJson(self::URI.'/'.$stage, ['is_active' => false, 'name_ar' => 'مرفوض'])
            ->assertConflict()->assertExactJson(['message' => 'The educational stage has active student enrollments.']);

        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_historical_enrollments_transfers_curriculum_and_teacher_assignments_survive_deactivation(): void
    {
        $stage = $this->createStage();
        $year = $this->createYear(2025);
        $grade = $this->createGrade($stage);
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
        $tables = ['grade_levels', 'class_sections', 'student_enrollments', 'student_section_transfers', 'curriculum_subjects', 'teacher_class_assignments'];
        $before = $this->rows(...$tables);

        $this->patchJson(self::URI.'/'.$stage, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_reactivation_is_explicit_preserves_related_records_and_repeats_without_writes(): void
    {
        $stage = $this->createStage(['is_active' => false]);
        $year = $this->createYear(2026);
        $grade = $this->createGrade($stage, active: false);
        $this->createSection($year, $grade, active: false);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $tables = ['grade_levels', 'class_sections', 'student_enrollments'];
        $children = $this->rows(...$tables);
        $before = $this->stageRow($stage);
        $path = self::URI.'/'.$stage;

        $this->patchJson($path, ['is_active' => true])->assertOk()->assertExactJson(['data' => [
            'id' => $stage, 'code' => 'primary', 'name_ar' => 'الابتدائية', 'name_en' => null, 'display_order' => 1, 'is_active' => true,
        ]]);
        $reactivated = $this->stageRow($stage);
        $this->assertNotSame($before->updated_at, $reactivated->updated_at);
        $writes = [];
        $this->recordStageUpdates($writes);

        $this->patchJson($path, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertSame([], $writes);
        $this->assertEquals($reactivated, $this->stageRow($stage));
        $this->assertSame($children, $this->rows(...$tables));
        $this->assertDatabaseCount('educational_stages', 1);
    }

    public function test_real_postgresql_table_lock_contention_returns_a_sanitized_conflict(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $name = 'educational_stage_contention';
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
            $other->statement('LOCK TABLE public.educational_stages IN SHARE MODE NOWAIT');

            $this->patchJson(self::URI.'/1', ['is_active' => false])->assertConflict()
                ->assertExactJson(['message' => 'The educational stage conflicts with another change.']);
            Exceptions::assertReported(fn (QueryException $error): bool => $error->getCode() === '55P03'
                && $error->getSql() === 'LOCK TABLE public.educational_stages IN ROW EXCLUSIVE MODE NOWAIT');
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertDatabaseCount('educational_stages', 0);
    }

    public function test_stage_writes_leave_school_settings_and_rbac_unchanged(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        DB::table('school_settings')->insert([
            ['key' => 'academic.terms_count', 'value' => '2', 'type' => 'integer', 'group' => 'academic', 'is_system' => false],
            ['key' => 'security.rbac_upgrade.v4', 'value' => '{"target_version":4}', 'type' => 'json', 'group' => 'security', 'is_system' => true],
        ]);
        $tables = ['school_settings', 'users', 'roles', 'permissions', 'role_user', 'permission_role'];
        $before = $this->rows(...$tables);

        $stage = $this->postJson(self::URI, $this->payload())->assertCreated()->json('data.id');
        $this->patchJson(self::URI.'/'.$stage, ['is_active' => false])->assertOk();
        $this->patchJson(self::URI.'/'.$stage, ['is_active' => true])->assertOk();

        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_stage_writes_and_related_fixtures_are_removed_by_rollback(): void
    {
        $connection = DB::connection('pgsql');
        $outerLevel = $connection->transactionLevel();
        $this->assertTrue($outerLevel > 0);
        $tables = ['educational_stages', 'academic_years', 'grade_levels', 'class_sections', 'students', 'student_enrollments',
            'users', 'roles', 'permissions', 'role_user', 'permission_role'];
        $before = $this->rows(...$tables);
        $connection->beginTransaction();

        try {
            $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
            $stage = $this->postJson(self::URI, $this->payload())->assertCreated()->json('data.id');
            $year = $this->createYear(2026);
            $grade = $this->createGrade($stage);
            $section = $this->createSection($year, $grade);
            $this->createEnrollment($this->createStudent(), $year, $grade, $section, 'withdrawn', '2026-09-01');
            $this->patchJson(self::URI.'/'.$stage, ['is_active' => false])->assertOk();
            $this->assertDatabaseCount('student_enrollments', 1);
        } finally {
            $connection->rollBack($outerLevel);
        }

        $this->assertSame($before, $this->rows(...$tables));
    }

    private function payload(array $attributes = []): array
    {
        return ['code' => 'primary', 'name_ar' => 'الابتدائية', 'display_order' => 1, ...$attributes];
    }

    private function createStage(array $attributes = []): int
    {
        return DB::table('educational_stages')->insertGetId($this->payload([
            'updated_at' => '2025-01-01 00:00:00+00', ...$attributes,
        ]));
    }

    private function stageRow(int $id): object
    {
        return DB::table('educational_stages')->find($id);
    }

    private function createYear(int $year, bool $current = false): int
    {
        $next = $year + 1;

        return DB::table('academic_years')->insertGetId([
            'name' => "{$year}/{$next}", 'start_date' => "{$year}-09-01", 'end_date' => "{$next}-06-30", 'is_current' => $current,
        ]);
    }

    private function createGrade(int $stage, bool $active = true): int
    {
        return DB::table('grade_levels')->insertGetId([
            'educational_stage_id' => $stage, 'code' => 'grade', 'name_ar' => 'صف', 'level_order' => 1, 'is_active' => $active,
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
        return DB::table('students')->insertGetId(['student_number' => 'stage-fixture', 'name_ar' => 'طالب']);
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

    private function recordStageUpdates(array &$writes): void
    {
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (str_starts_with($sql, 'update "public"."educational_stages"')) {
                $writes[] = $sql;
            }
        });
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'stage-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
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
