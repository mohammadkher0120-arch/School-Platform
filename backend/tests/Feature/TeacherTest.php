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

class TeacherTest extends TestCase
{
    use DatabaseTransactions;

    private const PATH = '/api/academic/teachers';

    private const VIEW = 'academic.teachers.view';

    private const MANAGE = 'academic.teachers.manage';

    private const PASSWORD = 'teacher-fixture-password';

    public function test_routes_require_a_session_and_independent_explicit_grants(): void
    {
        $path = self::PATH.'/1';
        foreach ([$this->get(self::PATH), $this->get($path), $this->post(self::PATH), $this->patch($path)] as $response) {
            $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.'])
                ->assertHeader('Cache-Control', 'no-store, private');
        }
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]));
        $this->actingAs($admin, 'web');
        $this->get($path)->assertForbidden()->assertExactJson(['message' => 'This action is unauthorized.']);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->get(self::PATH)->assertOk();
        $this->postJson(self::PATH, $this->profile())->assertForbidden();
        $this->patchJson($path, ['name_ar' => 'اسم آخر'])->assertForbidden();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->get($path)->assertForbidden();
        $this->deleteJson($path)->assertMethodNotAllowed();
        $this->assertDatabaseCount('teachers', 0);
    }

    public function test_creates_and_updates_the_profile_and_skips_an_unchanged_patch(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $profile = $this->profile() + [
            'national_id' => 'FIXTURE-NATIONAL-ID', 'specialization' => 'Mathematics', 'qualification' => 'Fixture degree',
            'hire_date' => '2026-09-01', 'gender' => 'female', 'birth_date' => '1990-01-01',
        ];
        $response = $this->postJson(self::PATH, $profile)->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        $id = $response->json('data.id');
        $this->assertIsString($id);
        $summary = ['id' => $id, 'employee_number' => 'EMP-001', 'name_ar' => 'معلم اختبار', 'name_en' => null, 'is_active' => true];
        $response->assertExactJson(['data' => $summary]);
        $this->assertDatabaseHas('teachers', ['id' => $id, 'national_id' => 'FIXTURE-NATIONAL-ID', 'user_id' => null]);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('teacher_class_assignments', 0);

        $path = self::PATH.'/'.$id;
        $this->get($path)->assertOk()->assertExactJson(['data' => [
            ...$summary, 'national_id' => 'FIXTURE-NATIONAL-ID', 'user_id' => null,
            'specialization' => 'Mathematics', 'qualification' => 'Fixture degree',
            'hire_date' => '2026-09-01', 'gender' => 'female', 'birth_date' => '1990-01-01',
        ]]);

        $linkedAccount = User::factory()->create();
        DB::table('teachers')->where('id', $id)->update(['user_id' => $linkedAccount->getKey()]);
        $assignment = $this->createAssignment($id);
        $previousAssignment = DB::table('teacher_class_assignments')->find($assignment);
        $summary['name_en'] = 'Updated name';
        $this->patchJson($path, ['name_en' => 'Updated name', 'qualification' => null])
            ->assertOk()->assertExactJson(['data' => $summary]);
        $this->assertDatabaseHas('teachers', [
            'id' => $id, 'name_en' => 'Updated name', 'qualification' => null, 'employee_number' => 'EMP-001',
            'national_id' => 'FIXTURE-NATIONAL-ID', 'user_id' => $linkedAccount->getKey(),
        ]);
        $this->assertEquals($previousAssignment, DB::table('teacher_class_assignments')->find($assignment));

        $writes = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (preg_match('/\A\s*(insert|update|delete|truncate)\b/i', $sql)) {
                $writes[] = $sql;
            }
        });
        $this->patchJson($path, ['name_en' => ' Updated name ', 'qualification' => null, 'hire_date' => '2026-09-01'])
            ->assertOk()->assertExactJson(['data' => $summary]);
        $this->assertSame([], $writes);
    }

    public function test_uses_a_private_bigint_keyset_cursor_and_excludes_soft_deleted_profiles(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $base = 9223372036854775756;
        $rows = [];
        for ($offset = 0; $offset <= 51; $offset++) {
            $rows[] = [
                'id' => $base + $offset, 'employee_number' => 'EMP-'.$offset, 'name_ar' => 'معلم اختبار',
                'deleted_at' => $offset === 0 ? now() : null,
            ];
        }
        DB::table('teachers')->insert(array_reverse($rows));
        $cursor = (string) ($base + 50);
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(50, 'data')
            ->assertJsonPath('data.0.id', (string) ($base + 1))->assertJsonPath('meta.next_after_id', $cursor)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson(self::PATH.'?after_id='.$cursor)->assertOk()->assertExactJson([
            'data' => [['id' => '9223372036854775807', 'employee_number' => 'EMP-51', 'name_ar' => 'معلم اختبار', 'name_en' => null, 'is_active' => true]],
            'meta' => ['next_after_id' => null],
        ]);
        $this->get(self::PATH.'/'.$base)->assertNotFound()->assertExactJson(['message' => 'The teacher profile was not found.']);
        $this->get(self::PATH.'/9223372036854775808')->assertNotFound();
        $this->getJson(self::PATH.'?after_id=1&after_id=2')->assertUnprocessable()->assertJsonValidationErrors('after_id');
    }

    public function test_rejects_non_json_unknown_and_immutable_fields_and_invalid_schema_values(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $profile = $this->profile();
        $this->post(self::PATH, $profile)->assertStatus(415);
        foreach (['user_id', 'id', 'is_active', 'deleted_at', 'created_at', 'assignments', 'unknown'] as $field) {
            $this->postJson(self::PATH, $profile + [$field => true])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $duplicate = '{"employee_number":"A","name_ar":"First","\u006eame_ar":"Second"}';
        $this->call('POST', self::PATH, [], [], [], ['CONTENT_TYPE' => 'application/json'], $duplicate)
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson(self::PATH, ['name_ar' => 'معلم اختبار'])->assertUnprocessable()->assertJsonValidationErrors('employee_number');
        $this->postJson(self::PATH, [
            'employee_number' => str_repeat('a', 51), 'name_ar' => str_repeat('a', 256), 'national_id' => 123,
            'specialization' => str_repeat('a', 151), 'qualification' => str_repeat('a', 151),
            'hire_date' => '2026-02-29', 'birth_date' => '0000-01-01', 'gender' => 'unknown',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'employee_number', 'name_ar', 'national_id', 'specialization', 'qualification', 'hire_date', 'birth_date', 'gender',
        ]);
        $this->postJson(self::PATH, $profile + ['hire_date' => ' '])->assertUnprocessable()->assertJsonValidationErrors('hire_date');
        foreach (['employee_number', 'user_id'] as $field) {
            $this->patchJson(self::PATH.'/1', [$field => 'CHANGED'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->assertDatabaseCount('teachers', 0);
    }

    public function test_postgresql_keeps_identifiers_reserved_after_soft_deletion_and_redacts_conflicts(): void
    {
        config(['app.debug' => true]);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        DB::table('teachers')->insert($this->profile() + ['national_id' => 'PRIVATE-FIXTURE-ID', 'deleted_at' => now()]);
        Log::shouldReceive('error')->twice()->with('Teacher profile request failed.', [
            'exception_type' => UniqueConstraintViolationException::class, 'sqlstate' => '23505',
        ]);
        $message = ['message' => 'A teacher with one of those identifiers already exists.'];
        $this->postJson(self::PATH, $this->profile())->assertConflict()->assertExactJson($message)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson(self::PATH, [
            'employee_number' => 'EMP-002', 'name_ar' => 'معلم اختبار', 'national_id' => 'PRIVATE-FIXTURE-ID',
        ])->assertConflict()->assertExactJson($message);
        $this->assertDatabaseCount('teachers', 1);
        $this->postJson(self::PATH, ['employee_number' => 'EMP-002', 'name_ar' => 'معلم اختبار'])->assertCreated();
    }

    public function test_session_authenticated_creation_enforces_csrf(): void
    {
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $id = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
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
        $this->withCredentials()->withCookie($session->getName(), $id);
        $this->postJson(self::PATH, $this->profile())->assertStatus(419)->assertExactJson(['message' => 'CSRF token mismatch.']);
        $this->assertDatabaseCount('teachers', 0);
        $session->flush();
        Auth::forgetGuards();
        $this->postJson(self::PATH, $this->profile(), ['X-CSRF-TOKEN' => $token])->assertCreated();
        $this->assertDatabaseCount('teachers', 1);
    }

    private function profile(): array
    {
        return ['employee_number' => 'EMP-001', 'name_ar' => 'معلم اختبار'];
    }

    private function createAssignment(string $teacher): int
    {
        $year = DB::table('academic_years')->insertGetId(['name' => '2026/2027', 'start_date' => '2026-09-01', 'end_date' => '2027-06-30']);
        $stage = DB::table('educational_stages')->insertGetId(['code' => 'primary', 'name_ar' => 'مرحلة اختبار', 'display_order' => 1]);
        $grade = DB::table('grade_levels')->insertGetId(['educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'صف اختبار', 'level_order' => 1]);
        $section = DB::table('class_sections')->insertGetId(['academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => 'S-1', 'name_ar' => 'شعبة اختبار']);
        $subject = DB::table('subjects')->insertGetId(['code' => 'MATH', 'name_ar' => 'رياضيات']);
        DB::table('curriculum_subjects')->insert(['academic_year_id' => $year, 'grade_level_id' => $grade, 'subject_id' => $subject]);

        return DB::table('teacher_class_assignments')->insertGetId([
            'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $section, 'subject_id' => $subject,
            'teacher_id' => $teacher, 'start_date' => '2026-09-01',
        ]);
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'teacher-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
