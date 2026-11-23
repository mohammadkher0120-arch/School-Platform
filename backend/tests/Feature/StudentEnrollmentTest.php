<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\DatabaseSafetyGuard;
use Tests\TestCase;

class StudentEnrollmentTest extends TestCase
{
    use DatabaseTransactions;

    private const VIEW = 'academic.enrollments.view';

    private const MANAGE = 'academic.enrollments.manage';

    private const PASSWORD = 'enrollment-fixture-password';

    private const PRIVATE_CACHE = 'no-store, private';

    public function test_guests_and_school_administrators_without_grants_are_denied(): void
    {
        $path = $this->path('1');
        $this->enforceCsrf();
        foreach ([$this->get($path), $this->get($path.'/1'), $this->postJson($path, $this->payload('1', '1'))] as $response) {
            $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }

        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]));
        $this->actingAs($admin, 'web');
        foreach ([$this->get($path), $this->get($path.'/1'), $this->postJson($path, $this->payload('1', '1'))] as $response) {
            $response->assertForbidden()->assertExactJson(['message' => 'This action is unauthorized.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
        $this->assertDatabaseCount('student_enrollments', 0);
    }

    public function test_view_and_manage_permissions_are_independent_and_no_update_or_delete_route_exists(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $existing = $this->createEnrollment($this->createStudent(), $year, $grade, $section);
        $payload = $this->payload($this->createStudent(), $section);
        $path = $this->path($year);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson($path)->assertOk();
        $this->getJson($path.'/'.$existing)->assertOk();
        $this->postJson($path, $payload)->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->getJson($path)->assertForbidden();
        $this->getJson($path.'/'.$existing)->assertForbidden();
        $this->postJson($path, $payload)->assertCreated();
        $this->patchJson($path.'/'.$existing, ['status' => 'withdrawn'])->assertMethodNotAllowed();
        $this->deleteJson($path.'/'.$existing)->assertMethodNotAllowed()->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertDatabaseHas('student_enrollments', ['id' => $existing, 'status' => 'active']);
        $this->assertDatabaseCount('student_enrollments', 2);
    }

    public function test_session_authenticated_creation_requires_a_valid_csrf_token(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $payload = $this->payload($this->createStudent(), $section);
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $sessionId);

        $path = $this->path($year);
        $this->postJson($path, $payload)->assertStatus(419)
            ->assertExactJson(['message' => 'CSRF token mismatch.'])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->postJson($path, $payload, ['X-CSRF-TOKEN' => 'invalid'])->assertStatus(419);
        $this->assertDatabaseCount('student_enrollments', 0);

        $session->flush();
        Auth::forgetGuards();
        $this->postJson($path, $payload, ['X-CSRF-TOKEN' => $token])->assertCreated();
        $this->assertDatabaseCount('student_enrollments', 1);
    }

    public function test_creates_one_active_enrollment_with_parent_first_locks_and_preserves_related_history(): void
    {
        $operator = $this->userWithPermissions(self::MANAGE);
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade, ['capacity' => 1]);
        $student = $this->createStudent(['national_id' => 'fixture identity']);
        $prior = $this->createYear(['name' => '2025/2026', 'start_date' => '2025-09-01', 'end_date' => '2026-06-30']);
        $source = $this->createSection($prior, $grade);
        $destination = $this->createSection($prior, $grade);
        $from = $this->createEnrollment($student, $prior, $grade, $source, ['status' => 'transferred', 'enrollment_date' => '2025-09-01']);
        $to = $this->createEnrollment($student, $prior, $grade, $destination, ['status' => 'withdrawn', 'enrollment_date' => '2025-12-01']);
        DB::table('student_section_transfers')->insert([
            'student_id' => $student, 'academic_year_id' => $prior, 'from_enrollment_id' => $from, 'to_enrollment_id' => $to,
            'from_class_section_id' => $source, 'to_class_section_id' => $destination,
            'transferred_by_user_id' => $operator->id, 'transfer_date' => '2025-12-01',
        ]);
        $guardian = DB::table('guardians')->insertGetId(['name_ar' => 'ولي أمر اختبار']);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian, 'student_id' => $student, 'relationship_type' => 'mother']);
        $tables = ['users', 'students', 'academic_years', 'educational_stages', 'grade_levels', 'class_sections',
            'guardians', 'guardian_student', 'student_section_transfers', 'teacher_class_assignments'];
        $before = $this->snapshot($tables);
        $priorEnrollments = DB::table('student_enrollments')->where('academic_year_id', $prior)->orderBy('id')->get()->all();
        $this->actingAs($operator, 'web');

        $lockOrder = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql, array $bindings) use (&$lockOrder, $section): void {
            if (str_starts_with($sql, 'LOCK TABLE ')) {
                $lockOrder[] = $sql;
            } elseif (preg_match('/from "public"\."([a-z_]+)".* (for (?:no key )?(?:share|update) nowait)\z/', $sql, $match)) {
                $lockOrder[] = [$match[1], $match[2]];
            } elseif (str_starts_with($sql, 'select count(*) as "aggregate" from "public"."student_enrollments"')
                && array_map('strval', $bindings) === [$section, 'active']) {
                $lockOrder[] = 'active count';
            }
        });

        $response = $this->postJson($this->path($year), $this->payload($student, $section, [
            'enrollment_date' => '2026-09-01', 'enrollment_type' => 'new_admission',
        ]))->assertCreated()->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $id = $response->json('data.id');
        $this->assertIsString($id);
        $data = [
            'id' => $id, 'student_id' => $student, 'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $section,
            'enrollment_date' => '2026-09-01', 'end_date' => null, 'enrollment_type' => 'new_admission', 'status' => 'active',
        ];
        $response->assertExactJson(['data' => $data]);
        $this->assertDatabaseHas('student_enrollments', [...$data, 'notes' => null]);
        $this->assertSame([
            'LOCK TABLE public.academic_years, public.educational_stages, public.grade_levels IN ROW SHARE MODE NOWAIT',
            'LOCK TABLE public.class_sections IN ROW EXCLUSIVE MODE NOWAIT',
            'LOCK TABLE public.students IN ROW SHARE MODE NOWAIT',
            'LOCK TABLE public.student_enrollments IN ROW EXCLUSIVE MODE NOWAIT',
            ['academic_years', 'for share nowait'], ['educational_stages', 'for share nowait'],
            ['grade_levels', 'for share nowait'], ['class_sections', 'for update nowait'],
            ['students', 'for no key update nowait'], 'active count',
        ], $lockOrder);
        $this->assertSame($before, $this->snapshot($tables));
        $this->assertEquals($priorEnrollments, DB::table('student_enrollments')->where('academic_year_id', $prior)->orderBy('id')->get()->all());
        $this->assertDatabaseHas('academic_years', ['id' => $year, 'is_current' => false]);
        $this->assertDatabaseCount('student_enrollments', 3);
    }

    public function test_rejects_unknown_duplicate_server_controlled_and_incorrectly_typed_json_fields(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $payload = $this->payload($this->createStudent(), $this->createSection($year, $grade));
        $path = $this->path($year);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $headers = ['CONTENT_TYPE' => 'application/json'];
        $this->post($path, $payload)->assertStatus(415)->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        foreach (['[]', '{}', 'null', '{"student_id":'] as $body) {
            $this->call('POST', $path, [], [], [], $headers, $body)->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        foreach (['id', 'academic_year_id', 'grade_level_id', 'status', 'end_date', 'notes', 'created_at', 'unknown'] as $field) {
            $this->postJson($path, [...$payload, $field => 'fixture'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        foreach (array_keys($payload) as $field) {
            $missing = array_diff_key($payload, [$field => true]);
            $this->postJson($path, $missing)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        foreach (['"student_id":1', '"\u0073tudent_id":"9"', '"class_section_id":null', '"enrollment_date":{}', '"enrollment_type":"regular"'] as $duplicate) {
            $body = '{'.$duplicate.','.substr($json, 1);
            $this->call('POST', $path, [], [], [], $headers, $body)->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        foreach ([
            ['student_id', 1], ['student_id', true], ['student_id', '9223372036854775808'], ['student_id', '0'],
            ['class_section_id', ['1']], ['class_section_id', '-1'], ['class_section_id', '1.0'], ['class_section_id', ' 1'],
            ['enrollment_date', 20261001], ['enrollment_date', '2027-02-29'], ['enrollment_date', '2026-9-01'],
            ['enrollment_date', '0000-09-01'], ['enrollment_type', 'transfer_internal'], ['enrollment_type', 're_enrollment'],
            ['enrollment_type', 'regular '], ['enrollment_type', false],
        ] as [$field, $value]) {
            $this->postJson($path, [...$payload, $field => $value])->assertUnprocessable()->assertJsonValidationErrors($field)
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
        $this->postJson($path.'?status=active', $payload)->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertDatabaseCount('student_enrollments', 0);
    }

    public function test_enrollment_dates_must_be_within_the_inclusive_year_range(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $student = $this->createStudent();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');

        foreach (['2026-08-31', '2027-07-01'] as $date) {
            $this->postJson($this->path($year), $this->payload($student, $section, ['enrollment_date' => $date]))
                ->assertUnprocessable()->assertJsonValidationErrors('enrollment_date');
        }
        $this->assertDatabaseCount('student_enrollments', 0);
        $this->postJson($this->path($year), $this->payload($student, $section, ['enrollment_date' => '2026-09-01']))->assertCreated();
        $this->postJson($this->path($year), $this->payload($this->createStudent(), $section, ['enrollment_date' => '2027-06-30']))->assertCreated();
    }

    public function test_missing_cross_year_and_inactive_academic_resources_are_rejected(): void
    {
        [$year, $stage, $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $otherYear = $this->createYear(['name' => 'Other year', 'start_date' => '2027-09-01', 'end_date' => '2028-06-30']);
        $student = $this->createStudent();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $path = $this->path($year);
        $payload = $this->payload($student, $section);

        $this->postJson($this->path($otherYear), $payload)->assertNotFound();
        $this->postJson($this->path('9223372036854775807'), $payload)->assertNotFound();
        $this->postJson($path, $this->payload($student, '9223372036854775807'))->assertNotFound()
            ->assertExactJson(['message' => 'The enrollment resource was not found.']);
        foreach ([
            ['academic_years', $year, 'is_locked', true, false, 'The academic year is locked.'],
            ['educational_stages', $stage, 'is_active', false, true, 'The educational stage is inactive.'],
            ['educational_stages', $stage, 'code', 'legacy', 'primary', 'The educational stage is not eligible for enrollment.'],
            ['grade_levels', $grade, 'is_active', false, true, 'The grade level is inactive.'],
            ['class_sections', $section, 'is_active', false, true, 'The class section is inactive.'],
        ] as [$table, $id, $column, $invalid, $original, $message]) {
            DB::table($table)->where('id', $id)->update([$column => $invalid]);
            $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => $message])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
            DB::table($table)->where('id', $id)->update([$column => $original]);
        }
        $this->assertDatabaseCount('student_enrollments', 0);
    }

    public function test_missing_deleted_and_non_active_students_cannot_enroll(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $deleted = $this->createStudent(['deleted_at' => '2026-09-02 00:00:00+00']);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $path = $this->path($year);

        foreach ([$deleted, '9223372036854775807'] as $student) {
            $this->postJson($path, $this->payload($student, $section))->assertNotFound()
                ->assertExactJson(['message' => 'The enrollment resource was not found.']);
        }
        foreach (['graduated', 'transferred_out', 'withdrawn', 'suspended'] as $status) {
            $student = $this->createStudent(['status' => $status]);
            $this->postJson($path, $this->payload($student, $section))->assertConflict()
                ->assertExactJson(['message' => 'The student is not eligible for enrollment.']);
        }
        $this->assertDatabaseCount('student_enrollments', 0);
        $this->postJson($path, $this->payload($this->createStudent(), $section))->assertCreated();
    }

    public function test_section_gender_rules_cover_male_female_and_unspecified_students(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        foreach ([
            ['boys', ['male']],
            ['girls', ['female']],
            ['mixed', ['male', 'female', null]],
            [null, ['male', 'female', null]],
        ] as [$sectionGender, $allowed]) {
            $section = $this->createSection($year, $grade, ['gender' => $sectionGender]);
            foreach (['male', 'female', null] as $gender) {
                $student = $this->createStudent(['gender' => $gender]);
                $response = $this->postJson($this->path($year), $this->payload($student, $section));
                if (in_array($gender, $allowed, true)) {
                    $response->assertCreated()->assertJsonPath('data.student_id', $student);
                } else {
                    $response->assertConflict()->assertExactJson(['message' => 'The student is not eligible for this class section.']);
                    $this->assertDatabaseMissing('student_enrollments', ['student_id' => $student, 'academic_year_id' => $year]);
                }
            }
        }
        $this->assertDatabaseCount('student_enrollments', 8);
    }

    public function test_capacity_counts_only_active_enrollments_in_the_locked_section(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $limited = $this->createSection($year, $grade, ['capacity' => 1]);
        $unlimited = $this->createSection($year, $grade);
        $historical = $this->createEnrollment($this->createStudent(), $year, $grade, $limited, ['status' => 'withdrawn']);
        $this->createEnrollment($this->createStudent(), $year, $grade, $unlimited);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $path = $this->path($year);
        $first = $this->createStudent();
        $next = $this->createStudent();

        $this->postJson($path, $this->payload($first, $limited))->assertCreated();
        $this->postJson($path, $this->payload($next, $limited))->assertConflict()
            ->assertExactJson(['message' => 'The class section has reached capacity.']);
        $this->assertDatabaseMissing('student_enrollments', ['student_id' => $next, 'academic_year_id' => $year]);
        $this->postJson($path, $this->payload($next, $unlimited))->assertCreated();
        $this->postJson($path, $this->payload($this->createStudent(), $unlimited))->assertCreated();

        $this->assertSame(1, DB::table('student_enrollments')->where('class_section_id', $limited)->where('status', 'active')->count());
        $this->assertSame(3, DB::table('student_enrollments')->where('class_section_id', $unlimited)->where('status', 'active')->count());
        $this->assertDatabaseHas('student_enrollments', ['id' => $historical, 'class_section_id' => $limited, 'status' => 'withdrawn']);
    }

    public function test_existing_active_and_historical_enrollments_block_a_new_record_in_the_same_year(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $firstSection = $this->createSection($year, $grade);
        $target = $this->createSection($year, $grade);
        $students = [];
        foreach (['active', 'withdrawn', 'transferred'] as $status) {
            $student = $this->createStudent();
            $this->createEnrollment($student, $year, $grade, $firstSection, ['status' => $status]);
            $students[] = $student;
        }
        $before = DB::table('student_enrollments')->orderBy('id')->get()->all();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        foreach ($students as $student) {
            $this->postJson($this->path($year), $this->payload($student, $target))->assertConflict()
                ->assertExactJson(['message' => 'The student already has an enrollment in this academic year.']);
        }
        $this->assertEquals($before, DB::table('student_enrollments')->orderBy('id')->get()->all());
    }

    public function test_year_scoped_keyset_pagination_keeps_bigint_precision_and_historical_privacy(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $otherYear = $this->createYear(['name' => 'Other year', 'start_date' => '2027-09-01', 'end_date' => '2028-06-30']);
        $otherSection = $this->createSection($otherYear, $grade);
        $student = $this->createStudent([
            'id' => '9223372036854775807', 'national_id' => 'fixture identity', 'deleted_at' => '2026-12-02 00:00:00+00',
        ]);
        $this->createEnrollment($student, $otherYear, $grade, $otherSection, ['status' => 'withdrawn']);
        $expected = [];
        $rows = [];
        $base = 9223372036854775756;
        for ($offset = 0; $offset < 52; $offset++) {
            $data = [
                'id' => (string) ($base + $offset), 'student_id' => $student, 'academic_year_id' => $year,
                'grade_level_id' => $grade, 'class_section_id' => $section,
                'enrollment_date' => '2026-10-01', 'end_date' => '2026-12-01',
                'enrollment_type' => 'transfer_internal', 'status' => 'withdrawn',
            ];
            $expected[] = $data;
            $rows[] = [...$data, 'notes' => 'fixture confidential note'];
        }
        DB::table('student_enrollments')->insert(array_reverse($rows));
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $queries = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$queries): void {
            if (str_contains($sql, 'from "public"."student_enrollments"')) {
                $queries[] = $sql;
            }
        });

        $path = $this->path($year);
        $cursor = $expected[49]['id'];
        $this->getJson($path)->assertOk()->assertExactJson([
            'data' => array_slice($expected, 0, 50), 'meta' => ['next_after_id' => $cursor],
        ])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->getJson($path.'?after_id='.$cursor)->assertOk()->assertExactJson([
            'data' => array_slice($expected, 50), 'meta' => ['next_after_id' => null],
        ]);
        $this->getJson($path.'?after_id=009223372036854775807')->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
        $this->getJson($path.'/9223372036854775807')->assertOk()
            ->assertExactJson(['data' => $expected[51]])->assertHeader('Cache-Control', self::PRIVATE_CACHE);

        $this->assertCount(4, $queries);
        foreach (array_slice($queries, 0, 3) as $sql) {
            $this->assertStringContainsString('"academic_year_id" = ?', $sql);
            $this->assertStringContainsString('order by "id" asc limit 51', $sql);
            $this->assertStringNotContainsString('offset', $sql);
        }
        $this->assertStringContainsString('"id" > ?', $queries[1]);
    }

    public function test_read_rejects_invalid_query_and_missing_or_cross_year_resources(): void
    {
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $other = $this->createYear(['name' => 'Other year', 'start_date' => '2027-09-01', 'end_date' => '2028-06-30']);
        $id = $this->createEnrollment($this->createStudent(), $year, $grade, $section);
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $path = $this->path($year);
        $this->getJson($this->path($other))->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
        foreach ([
            'after_id=0', 'after_id=-1', 'after_id=1.0', 'after_id=%201%20', 'after_id=', 'after_id=9223372036854775808',
            'after_id=1&after_id=2', 'after_id=1&after%5Fid=2', 'after_id[]=1', 'student_id=1', 'after_id=1&sort=id',
        ] as $query) {
            $this->getJson($path.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors('after_id')
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
        $this->getJson($path.'/'.$id.'?after_id=1')->assertUnprocessable()->assertJsonValidationErrors('query');
        foreach ([$this->path($other).'/'.$id, $path.'/invalid', $path.'/0', $path.'/9223372036854775808', $this->path('9223372036854775807')] as $target) {
            $this->get($target)->assertNotFound()->assertExactJson(['message' => 'The enrollment resource was not found.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
    }

    public function test_revalidates_the_discovered_grade_under_lock_and_rolls_back_on_a_changed_parent(): void
    {
        [$year, $stage, $grade] = $this->academicStructure();
        $otherGrade = (string) DB::table('grade_levels')->insertGetId([
            'educational_stage_id' => $stage, 'code' => 'G-2', 'name_ar' => 'صف اختبار', 'level_order' => 2,
        ]);
        $section = $this->createSection($year, $grade);
        $student = $this->createStudent();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $injected = false;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$injected, $section, $otherGrade): void {
            if (! $injected && str_contains($sql, 'from "public"."class_sections"') && str_ends_with($sql, ' for update nowait')) {
                $injected = true;
                DB::table('class_sections')->where('id', $section)->update(['grade_level_id' => $otherGrade]);
            }
        });

        $this->postJson($this->path($year), $this->payload($student, $section))->assertConflict()
            ->assertExactJson(['message' => 'The academic structure changed. Retry the enrollment.']);
        $this->assertTrue($injected);
        $this->assertDatabaseHas('class_sections', ['id' => $section, 'grade_level_id' => $grade]);
        $this->assertDatabaseCount('student_enrollments', 0);
    }

    public function test_postgresql_partial_unique_index_rejects_a_second_active_enrollment_and_rolls_back(): void
    {
        config(['app.debug' => true]);
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $otherSection = $this->createSection($year, $grade);
        $student = $this->createStudent();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        Log::shouldReceive('error')->once()->with('Student enrollment request failed.', [
            'exception_type' => UniqueConstraintViolationException::class, 'sqlstate' => '23505',
        ]);
        $injected = false;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$injected, $student, $year, $grade, $otherSection): void {
            if (! $injected && str_starts_with($sql, 'insert into "public"."student_enrollments"')) {
                $injected = true;
                $this->createEnrollment($student, $year, $grade, $otherSection);
            }
        });

        $path = $this->path($year);
        $payload = $this->payload($student, $section);
        $this->postJson($path, $payload)->assertConflict()
            ->assertExactJson(['message' => 'The student already has an enrollment in this academic year.'])
            ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertTrue($injected);
        $this->assertDatabaseCount('student_enrollments', 0);
        $this->postJson($path, $payload)->assertCreated();
        $this->assertDatabaseCount('student_enrollments', 1);
    }

    public function test_real_postgresql_table_lock_conflict_returns_a_private_409_without_writes(): void
    {
        config(['app.debug' => true]);
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade, ['capacity' => 1]);
        $payload = $this->payload($this->createStudent(), $section);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        Log::shouldReceive('error')->once()->with('Student enrollment request failed.', [
            'exception_type' => QueryException::class, 'sqlstate' => '55P03',
        ]);

        $name = 'enrollment_table_contention';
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
            $other->statement('LOCK TABLE public.student_enrollments IN SHARE MODE NOWAIT');

            $this->postJson($this->path($year), $payload)->assertConflict()
                ->assertExactJson(['message' => 'The enrollment conflicts with another change.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }
        $this->assertDatabaseCount('student_enrollments', 0);
        $this->postJson($this->path($year), $payload)->assertCreated();
    }

    public function test_unrelated_unique_errors_are_redacted_in_the_response_and_log(): void
    {
        config(['app.debug' => true]);
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $payload = $this->payload($this->createStudent(), $section);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        Log::shouldReceive('error')->once()->with('Student enrollment request failed.', [
            'exception_type' => UniqueConstraintViolationException::class, 'sqlstate' => '23505',
        ]);
        $injected = false;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$injected): void {
            if (! $injected && str_starts_with($sql, 'insert into "public"."student_enrollments"')) {
                $injected = true;
                DB::unprepared(<<<'SQL'
                    DO $$ BEGIN
                        RAISE EXCEPTION 'duplicate key value violates unique constraint "uq_student_enrollments_ref"'
                            USING ERRCODE = '23505', DETAIL = 'Private fixture value "idx_student_enrollments_single_active"';
                    END $$;
                    SQL);
            }
        });

        $this->postJson($this->path($year), $payload)->assertInternalServerError()
            ->assertExactJson(['message' => 'The student enrollments are temporarily unavailable.'])
            ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertTrue($injected);
        $this->assertDatabaseCount('student_enrollments', 0);
        $this->postJson($this->path($year), $payload)->assertCreated();
    }

    public function test_transaction_conflicts_return_a_private_409_without_retrying_the_insert(): void
    {
        config(['app.debug' => true]);
        [$year, , $grade] = $this->academicStructure();
        $section = $this->createSection($year, $grade);
        $payload = $this->payload($this->createStudent(), $section);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $failure = null;
        $attempts = 0;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$failure, &$attempts): void {
            if (str_starts_with($sql, 'insert into "public"."student_enrollments"')) {
                $attempts++;
                if ($failure !== null) {
                    $error = $failure;
                    $failure = null;
                    DB::unprepared($error);
                }
            }
        });

        foreach ([
            <<<'SQL'
                DO $$ BEGIN
                    RAISE EXCEPTION 'could not serialize access' USING ERRCODE = '40001';
                END $$;
                SQL,
            <<<'SQL'
                DO $$ BEGIN
                    RAISE EXCEPTION 'deadlock detected' USING ERRCODE = '40P01';
                END $$;
                SQL,
        ] as $error) {
            $failure = $error;
            $attempts = 0;
            $this->postJson($this->path($year), $payload)->assertConflict()
                ->assertExactJson(['message' => 'The enrollment conflicts with another change.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
            $this->assertSame(1, $attempts);
            $this->assertDatabaseCount('student_enrollments', 0);
        }
        $this->postJson($this->path($year), $payload)->assertCreated();
    }

    private function path(string $year): string
    {
        return '/api/academic/years/'.$year.'/enrollments';
    }

    private function payload(string $student, string $section, array $overrides = []): array
    {
        return [
            'student_id' => $student, 'class_section_id' => $section,
            'enrollment_date' => '2026-10-01', 'enrollment_type' => 'regular', ...$overrides,
        ];
    }

    /** @return array{string, string, string} */
    private function academicStructure(): array
    {
        $year = $this->createYear();
        $stage = (string) DB::table('educational_stages')->insertGetId([
            'code' => 'primary', 'name_ar' => 'مرحلة اختبار', 'display_order' => 1,
        ]);
        $grade = (string) DB::table('grade_levels')->insertGetId([
            'educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'صف اختبار', 'level_order' => 1,
        ]);

        return [$year, $stage, $grade];
    }

    private function createYear(array $overrides = []): string
    {
        return (string) DB::table('academic_years')->insertGetId([
            'name' => '2026/2027', 'start_date' => '2026-09-01', 'end_date' => '2027-06-30', ...$overrides,
        ]);
    }

    private function createSection(string $year, string $grade, array $overrides = []): string
    {
        return (string) DB::table('class_sections')->insertGetId([
            'academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => (string) Str::uuid(),
            'name_ar' => 'شعبة اختبار', ...$overrides,
        ]);
    }

    private function createStudent(array $overrides = []): string
    {
        return (string) DB::table('students')->insertGetId([
            'student_number' => (string) Str::uuid(), 'name_ar' => 'طالب اختبار', ...$overrides,
        ]);
    }

    private function createEnrollment(string $student, string $year, string $grade, string $section, array $overrides = []): string
    {
        return (string) DB::table('student_enrollments')->insertGetId([
            'student_id' => $student, 'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $section,
            'enrollment_date' => '2026-10-01', 'enrollment_type' => 'regular', ...$overrides,
        ]);
    }

    private function snapshot(array $tables): array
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
        $role = Role::query()->forceCreate(['name' => 'enrollment-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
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
