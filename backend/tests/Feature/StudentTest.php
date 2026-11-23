<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentTest extends TestCase
{
    use DatabaseTransactions;

    private const PATH = '/api/academic/students';

    private const VIEW = 'academic.students.view';

    private const MANAGE = 'academic.students.manage';

    private const PASSWORD = 'student-profile-fixture-password';

    private const PRIVATE_CACHE = 'no-store, private';

    public function test_guests_are_denied_on_all_four_routes_with_private_json_errors(): void
    {
        $this->enforceCsrf();
        $path = self::PATH;
        foreach ([
            $this->get($path),
            $this->get($path.'/1'),
            $this->postJson($path, $this->payload()),
            $this->patchJson($path.'/1', ['name_ar' => 'طالب']),
        ] as $response) {
            $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
        $this->assertDatabaseCount('students', 0);
    }

    public function test_view_and_manage_are_independent_and_school_admin_requires_explicit_grants(): void
    {
        $id = $this->createStudent('Existing');
        $path = self::PATH;
        $detail = $path.'/'.$id;
        $admin = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]);
        $admin->roles()->attach($role);
        $this->actingAs($admin, 'web');

        foreach ([
            $this->get($path),
            $this->get($detail),
            $this->postJson($path, $this->payload()),
            $this->patchJson($detail, ['name_ar' => 'مرفوض']),
        ] as $response) {
            $response->assertForbidden()->assertExactJson(['message' => 'This action is unauthorized.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson($path)->assertOk();
        $this->getJson($detail)->assertOk();
        $this->postJson($path, $this->payload())->assertForbidden();
        $this->patchJson($detail, ['name_ar' => 'مرفوض'])->assertForbidden();
        $this->assertDatabaseCount('students', 1);

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->getJson($path)->assertForbidden();
        $this->getJson($detail)->assertForbidden();
        $this->postJson($path, $this->payload())->assertCreated();
        $this->patchJson($detail, ['name_ar' => 'تصحيح'])->assertOk();
    }

    public function test_session_authenticated_writes_require_valid_csrf_tokens(): void
    {
        $id = $this->createStudent('Existing');
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $sessionId);

        $detail = self::PATH.'/'.$id;
        $this->postJson(self::PATH, $this->payload())->assertStatus(419)
            ->assertExactJson(['message' => 'CSRF token mismatch.'])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->patchJson($detail, ['name_ar' => 'مرفوض'], ['X-CSRF-TOKEN' => 'invalid'])->assertStatus(419)
            ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertDatabaseCount('students', 1);
        $this->assertSame('طالب اختبار', $this->studentRow($id)->name_ar);

        $session->flush();
        Auth::forgetGuards();
        $headers = ['X-CSRF-TOKEN' => $token];
        $this->postJson(self::PATH, $this->payload(), $headers)->assertCreated();
        $this->patchJson($detail, ['name_ar' => 'تصحيح'], $headers)->assertOk()->assertJsonPath('data.name_ar', 'تصحيح');
    }

    public function test_empty_collection_has_no_cursor(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web')->get(self::PATH)
            ->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]])
            ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
    }

    public function test_keyset_pages_are_ordered_exact_and_preserve_bigint_precision(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $base = 9223372036854775755;
        $rows = [];
        $expected = [];
        for ($offset = 0; $offset <= 52; $offset++) {
            $id = (string) ($base + $offset);
            $summary = [
                'id' => $id, 'student_number' => 'Profile-'.$offset, 'name_ar' => 'طالب اختبار',
                'name_en' => null, 'status' => 'suspended',
            ];
            $rows[] = [...$summary, 'deleted_at' => $offset === 0 ? '2026-01-01 00:00:00+00' : null];
            if ($offset !== 0) {
                $expected[] = $summary;
            }
        }
        DB::table('students')->insert(array_reverse($rows));

        $queries = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$queries): void {
            if (str_contains($sql, 'from "public"."students"')) {
                $queries[] = $sql;
            }
        });

        $firstPage = array_slice($expected, 0, 50);
        $cursor = $firstPage[49]['id'];
        $this->getJson(self::PATH)->assertOk()->assertExactJson([
            'data' => $firstPage, 'meta' => ['next_after_id' => $cursor],
        ])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->getJson(self::PATH.'?after_id='.$cursor)->assertOk()->assertExactJson([
            'data' => array_slice($expected, 50), 'meta' => ['next_after_id' => null],
        ]);
        $this->getJson(self::PATH.'?after_id=009223372036854775807')->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
        $this->getJson(self::PATH.'/9223372036854775807')->assertOk()->assertJsonPath('data.id', '9223372036854775807');

        $this->assertCount(4, $queries);
        foreach (array_slice($queries, 0, 3) as $sql) {
            $this->assertStringContainsString('order by "id" asc limit 51', $sql);
            $this->assertStringNotContainsString('offset', $sql);
        }
        $this->assertStringContainsString('"id" > ?', $queries[1]);
    }

    public function test_cursor_rejects_malformed_overflowing_repeated_and_unknown_parameters(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        foreach ([
            'after_id=0', 'after_id=-1', 'after_id=000', 'after_id=1.0', 'after_id=true', 'after_id=',
            'after_id=9223372036854775808', 'after_id=12345678901234567890123456789', 'after_id=%201%20',
            'after_id[]=1', 'after_id=1&after_id=2', 'after_id=1&after%5Fid=2', 'limit=50', 'after_id=1&sort=id',
        ] as $query) {
            $this->getJson(self::PATH.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors('after_id')
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
    }

    public function test_detail_exposes_only_the_profile_allowlist_with_private_cache_control(): void
    {
        $account = User::factory()->create();
        $id = $this->createStudent('Private', [
            'user_id' => $account->id, 'national_id' => 'Private identity', 'birth_place' => 'Private birthplace',
            'nationality' => 'Private nationality', 'name_en' => 'Student', 'gender' => 'female',
            'birth_date' => '2016-02-29', 'admission_date' => '2026-09-01', 'status' => 'withdrawn',
        ]);
        $guardian = DB::table('guardians')->insertGetId(['name_ar' => 'ولي أمر اختبار']);
        DB::table('guardian_student')->insert([
            'guardian_id' => $guardian, 'student_id' => $id, 'relationship_type' => 'mother', 'is_primary_contact' => true,
        ]);
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');

        $summary = [
            'id' => $id, 'student_number' => 'Private', 'name_ar' => 'طالب اختبار', 'name_en' => 'Student', 'status' => 'withdrawn',
        ];
        $this->getJson(self::PATH)->assertOk()
            ->assertExactJson(['data' => [$summary], 'meta' => ['next_after_id' => null]]);
        $this->getJson(self::PATH.'/'.$id)->assertOk()->assertExactJson(['data' => [
            ...$summary, 'national_id' => 'Private identity', 'gender' => 'female', 'birth_date' => '2016-02-29',
            'birth_place' => 'Private birthplace', 'nationality' => 'Private nationality', 'admission_date' => '2026-09-01',
            'archived' => false,
        ]])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
    }

    public function test_creation_preserves_student_number_and_creates_only_the_active_profile(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        DB::table('school_settings')->insert(['key' => 'academic.terms_count', 'value' => '2', 'type' => 'integer', 'group' => 'academic']);
        $protected = [
            'users', 'roles', 'permissions', 'role_user', 'permission_role', 'school_settings',
            'guardians', 'guardian_student', 'student_enrollments', 'student_section_transfers', 'class_sections',
        ];
        $before = $this->rows(...$protected);

        $response = $this->postJson(self::PATH, $this->payload([
            'student_number' => '  000aB  ', 'name_ar' => '  طالب اختبار  ', 'name_en' => '  Student  ',
            'gender' => 'male', 'birth_date' => '2016-02-29', 'admission_date' => '2026-09-01',
        ]))->assertCreated()->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $id = $response->json('data.id');
        $this->assertIsString($id);
        $data = [
            'id' => $id, 'student_number' => '000aB', 'name_ar' => 'طالب اختبار', 'name_en' => 'Student',
            'status' => 'active', 'gender' => 'male', 'birth_date' => '2016-02-29', 'admission_date' => '2026-09-01',
        ];
        $response->assertExactJson(['data' => [...$data, 'national_id' => null, 'birth_place' => null, 'nationality' => null, 'archived' => false]]);
        $this->assertDatabaseHas('students', [
            ...$data, 'user_id' => null, 'national_id' => null, 'birth_place' => null, 'nationality' => null, 'deleted_at' => null,
        ]);

        $optional = $this->postJson(self::PATH, $this->payload([
            'student_number' => '00042', 'name_en' => '   ', 'gender' => null, 'admission_date' => null,
        ]))->assertCreated();
        $optional->assertExactJson(['data' => [
            'id' => $optional->json('data.id'), 'student_number' => '00042', 'name_ar' => 'طالب اختبار',
            'name_en' => null, 'status' => 'active', 'gender' => null, 'birth_date' => null, 'admission_date' => null,
            'national_id' => null, 'birth_place' => null, 'nationality' => null, 'archived' => false,
        ]]);
        $this->assertSame($before, $this->rows(...$protected));
        $this->assertDatabaseCount('students', 2);
    }

    public function test_write_requests_enforce_strict_strings_lengths_gender_and_calendar_dates(): void
    {
        $id = $this->createStudent('Existing');
        $detail = self::PATH.'/'.$id;
        $before = $this->studentRow($id);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach (['student_number', 'name_ar'] as $field) {
            $payload = $this->payload();
            unset($payload[$field]);
            $this->postJson(self::PATH, $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        foreach ([123, true, null, '   ', str_repeat('أ', 51), "0001\0"] as $value) {
            $this->postJson(self::PATH, $this->payload(['student_number' => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors('student_number');
        }
        foreach ([
            ['name_ar', "\u{00A0}"], ['name_ar', str_repeat('أ', 256)], ['name_ar', null], ['name_ar', true],
            ['name_en', str_repeat('a', 256)], ['name_en', "Name\0"], ['name_en', ['Name']],
            ['gender', 'other'], ['gender', 'male '], ['gender', false], ['gender', ''],
            ['birth_date', '2019-02-29'], ['birth_date', '0000-01-01'], ['birth_date', '2024-2-09'], ['birth_date', 20240209],
            ['admission_date', '2024-02-30'], ['admission_date', '2024-02-29T00:00:00Z'], ['admission_date', ' '],
        ] as [$field, $value]) {
            $this->postJson(self::PATH, $this->payload([$field => $value]))->assertUnprocessable()
                ->assertJsonValidationErrors($field)->assertHeader('Cache-Control', self::PRIVATE_CACHE);
            $this->patchJson($detail, [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertEquals($before, $this->studentRow($id));
        $this->assertDatabaseCount('students', 1);

        $number = str_repeat('أ', 50);
        $name = str_repeat('أ', 255);
        $this->postJson(self::PATH, $this->payload(['student_number' => $number, 'name_ar' => $name, 'name_en' => str_repeat('a', 255)]))
            ->assertCreated()->assertJsonPath('data.student_number', $number)->assertJsonPath('data.name_ar', $name);
    }

    public function test_writes_reject_non_json_malformed_bodies_and_all_unapproved_fields(): void
    {
        $id = $this->createStudent('Existing', ['status' => 'suspended']);
        $detail = self::PATH.'/'.$id;
        $before = $this->studentRow($id);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $headers = ['CONTENT_TYPE' => 'application/json'];

        $this->post(self::PATH, $this->payload())->assertStatus(415)
            ->assertExactJson(['message' => 'Content-Type must be application/json.'])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->patch($detail, ['name_ar' => 'مرفوض'])->assertStatus(415);
        $this->call('POST', self::PATH, [], [], [], $headers, '{"student_number":')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        foreach (['{}', '[]', 'null'] as $body) {
            $this->call('PATCH', $detail, [], [], [], $headers, $body)->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        foreach ([
            'id', 'user_id', 'status', 'created_at', 'updated_at',
            'deleted_at', 'guardian_id', 'academic_year_id', 'grade_level_id', 'class_section_id', 'enrollment_id', 'unknown',
        ] as $field) {
            $this->postJson(self::PATH, $this->payload([$field => 'Fixture']))->assertUnprocessable()->assertJsonValidationErrors('payload');
            $this->patchJson($detail, [$field => 'Fixture'])->assertUnprocessable()->assertJsonValidationErrors($field === 'status' ? 'status' : 'payload');
        }
        $this->patchJson($detail, ['student_number' => 'Changed'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson(self::PATH.'?status=active', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson($detail.'?status=active', ['name_ar' => 'مرفوض'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->putJson($detail, [])->assertMethodNotAllowed()->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertEquals($before, $this->studentRow($id));
        $this->assertDatabaseCount('students', 1);
    }

    public function test_postgresql_reserves_duplicate_numbers_even_after_soft_deletion(): void
    {
        config(['app.debug' => true]);
        $this->createStudent('000aB');
        $this->createStudent('000xY', ['deleted_at' => '2026-01-01 00:00:00+00']);
        $before = $this->rows('students');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach ([' 000aB ', '000xY'] as $number) {
            $this->postJson(self::PATH, $this->payload(['student_number' => $number]))->assertConflict()
                ->assertExactJson(['message' => 'A student with that number already exists.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
        $this->assertSame($before, $this->rows('students'));
        $this->postJson(self::PATH, $this->payload())->assertCreated();
        $this->assertDatabaseCount('students', 3);
    }

    public function test_missing_invalid_and_soft_deleted_profiles_have_the_same_private_404(): void
    {
        config(['app.debug' => true]);
        $id = $this->createStudent('Deleted', ['deleted_at' => '2026-01-01 00:00:00+00']);
        $before = $this->studentRow($id);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $error = ['message' => 'The student profile was not found.'];

        foreach ([$id, '9223372036854775807', '9223372036854775808', '0', '-1', '01', 'invalid'] as $target) {
            $path = self::PATH.'/'.$target;
            $this->get($path)->assertNotFound()->assertExactJson($error)->assertHeader('Cache-Control', self::PRIVATE_CACHE);
            $this->patchJson($path, ['name_ar' => 'مرفوض'])->assertNotFound()->assertExactJson($error)
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
        $this->assertEquals($before, $this->studentRow($id));
    }

    public function test_partial_corrections_and_null_clearing_leave_existing_relationships_and_history_intact(): void
    {
        $operator = $this->userWithPermissions(self::MANAGE);
        $account = User::factory()->create();
        $id = $this->createStudent('Existing', [
            'name_en' => 'Original', 'gender' => 'male', 'birth_date' => '2016-02-29', 'admission_date' => '2025-09-01',
            'status' => 'graduated', 'user_id' => $account->id, 'national_id' => 'Fixture identity',
            'birth_place' => 'Fixture birthplace', 'nationality' => 'Fixture nationality',
        ]);
        $year = DB::table('academic_years')->insertGetId(['name' => '2025/2026', 'start_date' => '2025-09-01', 'end_date' => '2026-06-30']);
        $stage = DB::table('educational_stages')->insertGetId(['code' => 'primary', 'name_ar' => 'مرحلة', 'display_order' => 1]);
        $grade = DB::table('grade_levels')->insertGetId(['educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'صف', 'level_order' => 1]);
        $sections = [];
        $enrollments = [];
        foreach (['A' => 'transferred', 'B' => 'graduated'] as $code => $status) {
            $sections[$code] = DB::table('class_sections')->insertGetId([
                'academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => $code, 'name_ar' => 'شعبة '.$code,
            ]);
            $enrollments[$code] = DB::table('student_enrollments')->insertGetId([
                'student_id' => $id, 'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $sections[$code],
                'enrollment_date' => $code === 'A' ? '2025-09-01' : '2025-12-01', 'status' => $status, 'enrollment_type' => 'regular',
            ]);
        }
        DB::table('student_section_transfers')->insert([
            'student_id' => $id, 'academic_year_id' => $year, 'from_enrollment_id' => $enrollments['A'], 'to_enrollment_id' => $enrollments['B'],
            'from_class_section_id' => $sections['A'], 'to_class_section_id' => $sections['B'], 'transfer_date' => '2025-12-01',
            'transferred_by_user_id' => $operator->id,
        ]);
        $guardian = DB::table('guardians')->insertGetId(['name_ar' => 'ولي أمر اختبار']);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian, 'student_id' => $id, 'relationship_type' => 'father']);
        $tables = ['users', 'guardians', 'guardian_student', 'student_enrollments', 'student_section_transfers', 'class_sections'];
        $before = $this->rows(...$tables);
        $this->actingAs($operator, 'web');

        $detail = self::PATH.'/'.$id;
        $data = [
            'id' => $id, 'student_number' => 'Existing', 'name_ar' => 'اسم مصحح', 'name_en' => 'Original', 'status' => 'graduated',
            'gender' => 'female', 'birth_date' => '2016-02-29', 'admission_date' => '2025-09-01',
        ];
        $extra = ['national_id' => 'Fixture identity', 'birth_place' => 'Fixture birthplace', 'nationality' => 'Fixture nationality', 'archived' => false];
        $this->patchJson($detail, ['name_ar' => ' اسم مصحح ', 'gender' => 'female'])->assertOk()
            ->assertExactJson(['data' => [...$data, ...$extra]])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $nullable = ['name_en' => null, 'gender' => null, 'birth_date' => null, 'admission_date' => null];
        $this->patchJson($detail, $nullable)->assertOk()->assertExactJson(['data' => [...$data, ...$extra, ...$nullable]]);
        $this->assertDatabaseHas('students', [
            ...$data, ...$nullable, 'user_id' => $account->id, 'national_id' => 'Fixture identity',
            'birth_place' => 'Fixture birthplace', 'nationality' => 'Fixture nationality', 'deleted_at' => null,
        ]);
        $this->assertSame($before, $this->rows(...$tables));
    }

    public function test_no_op_uses_the_student_row_lock_without_rewriting_the_profile(): void
    {
        $id = $this->createStudent('Existing', ['birth_date' => '2016-02-29', 'gender' => 'female']);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $before = $this->studentRow($id);
        $locks = [];
        $updates = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$locks, &$updates): void {
            if (str_contains($sql, 'from "public"."students"') && str_ends_with($sql, ' for no key update nowait')) {
                $locks[] = $bindings;
            }
            if (str_starts_with($sql, 'update "public"."students"')) {
                $updates[] = $sql;
            }
        });

        $this->patchJson(self::PATH.'/'.$id, [
            'name_ar' => ' طالب اختبار ', 'name_en' => '  ', 'birth_date' => '2016-02-29', 'gender' => 'female',
        ])->assertOk()->assertJsonPath('data.id', $id);

        $this->assertSame([[$id]], $locks);
        $this->assertSame([], $updates);
        $this->assertEquals($before, $this->studentRow($id));
    }

    public function test_postgresql_nowait_sqlstate_returns_private_conflict_and_leaves_transaction_usable(): void
    {
        config(['app.debug' => true]);
        $id = $this->createStudent('Existing');
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $before = $this->studentRow($id);
        $injected = false;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$injected): void {
            if (! $injected && str_contains($sql, 'from "public"."students"') && str_ends_with($sql, ' for no key update nowait')) {
                $injected = true;
                DB::unprepared(<<<'SQL'
                    DO $$ BEGIN
                        RAISE EXCEPTION 'Private fixture lock detail' USING ERRCODE = '55P03';
                    END $$;
                    SQL);
            }
        });

        $path = self::PATH.'/'.$id;
        $this->patchJson($path, ['name_ar' => 'مرفوض'])->assertConflict()
            ->assertExactJson(['message' => 'The student profile conflicts with another change.'])
            ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertTrue($injected);
        $this->assertEquals($before, $this->studentRow($id));
        $this->patchJson($path, ['name_ar' => 'تصحيح'])->assertOk()->assertJsonPath('data.name_ar', 'تصحيح');
    }

    public function test_unrelated_unique_failure_rolls_back_creation_and_redacts_response_and_logs(): void
    {
        config(['app.debug' => true]);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        Log::shouldReceive('error')->once()->with('Student profile request failed.', [
            'exception_type' => UniqueConstraintViolationException::class,
            'sqlstate' => '23505',
        ]);
        $insertStarted = false;
        $injected = false;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$insertStarted, &$injected): void {
            if (str_starts_with($sql, 'insert into "public"."students"')) {
                $insertStarted = true;
            }
            if ($insertStarted && ! $injected && str_contains($sql, 'from "public"."students"')) {
                $injected = true;
                DB::unprepared(<<<'SQL'
                    DO $$ BEGIN
                        RAISE EXCEPTION 'duplicate key value violates unique constraint "students_user_id_unique"'
                            USING ERRCODE = '23505', DETAIL = 'Private fixture value "students_student_number_unique"';
                    END $$;
                    SQL);
            }
        });

        $this->postJson(self::PATH, $this->payload())->assertInternalServerError()
            ->assertExactJson(['message' => 'The student profiles are temporarily unavailable.'])
            ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertTrue($injected);
        $this->assertDatabaseCount('students', 0);
        $this->postJson(self::PATH, $this->payload())->assertCreated();
        $this->assertDatabaseCount('students', 1);
    }

    private function payload(array $fields = []): array
    {
        return ['student_number' => '0001', 'name_ar' => 'طالب اختبار', ...$fields];
    }

    private function createStudent(string $number, array $fields = []): string
    {
        return (string) DB::table('students')->insertGetId([
            'student_number' => $number, 'name_ar' => 'طالب اختبار', 'updated_at' => '2026-01-01 00:00:00+00', ...$fields,
        ]);
    }

    private function studentRow(string $id): object
    {
        return DB::table('students')->find($id);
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

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'student-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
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
