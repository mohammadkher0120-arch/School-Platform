<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CurriculumSubjectTest extends TestCase
{
    use DatabaseTransactions;

    private const VIEW = 'academic.curriculum.view';

    private const MANAGE = 'academic.curriculum.manage';

    public function test_routes_require_a_session_explicit_permissions_and_csrf_for_writes(): void
    {
        $path = $this->path(1, 1);
        $payload = ['subject_id' => 1];
        $this->get($path)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->postJson($path, $payload)->assertUnauthorized();

        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]));
        $this->actingAs($admin, 'web');
        $this->get($path.'/1')->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->postJson($path, $payload)->assertForbidden();
        $this->patchJson($path.'/1', ['weekly_periods' => 2])->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->get($path)->assertForbidden();
        $this->deleteJson($path.'/1')->assertMethodNotAllowed();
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
        $this->postJson($path, $payload)->assertStatus(419);
        $this->patchJson($path.'/1', ['weekly_periods' => 2])->assertStatus(419);
        $this->assertDatabaseCount('curriculum_subjects', 0);
    }

    public function test_creates_lists_and_updates_an_assignment_without_modifying_its_teacher_assignment(): void
    {
        $fixture = $this->academicFixture();
        $path = $this->path($fixture['year'], $fixture['grade']);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $this->getJson($path)->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
        $created = $this->postJson($path, ['subject_id' => $fixture['subject']])->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private');
        $id = $created->json('data.id');
        $this->assertIsInt($id);
        $data = [
            'id' => $id, 'academic_year_id' => $fixture['year'], 'grade_level_id' => $fixture['grade'],
            'subject_id' => $fixture['subject'], 'weekly_periods' => null, 'is_elective' => false,
        ];
        $created->assertExactJson(['data' => $data]);
        $this->getJson($path)->assertOk()->assertExactJson(['data' => [$data], 'meta' => ['next_after_id' => null]]);
        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('grade_levels', 1);
        $this->assertDatabaseCount('teacher_class_assignments', 0);

        $section = DB::table('class_sections')->insertGetId([
            'academic_year_id' => $fixture['year'], 'grade_level_id' => $fixture['grade'], 'section_code' => 'S-1', 'name_ar' => 'شعبة اختبار',
        ]);
        $teacher = DB::table('teachers')->insertGetId(['employee_number' => 'EMP-001', 'name_ar' => 'معلم اختبار']);
        DB::table('teacher_class_assignments')->insert([
            'academic_year_id' => $fixture['year'], 'grade_level_id' => $fixture['grade'], 'class_section_id' => $section,
            'subject_id' => $fixture['subject'], 'teacher_id' => $teacher, 'start_date' => '2026-09-01',
        ]);
        $teacherAssignment = DB::table('teacher_class_assignments')->sole();

        $data['weekly_periods'] = 4;
        $this->patchJson($path.'/'.$id, ['weekly_periods' => 4])->assertOk()->assertExactJson(['data' => $data]);
        $writes = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (preg_match('/\A\s*(insert|update|delete|truncate)\b/i', $sql)) {
                $writes[] = $sql;
            }
        });
        $this->patchJson($path.'/'.$id, ['weekly_periods' => 4, 'is_elective' => false])->assertOk()->assertExactJson(['data' => $data]);
        $this->assertSame([], $writes);

        $data['weekly_periods'] = null;
        $data['is_elective'] = true;
        $this->patchJson($path.'/'.$id, ['weekly_periods' => null, 'is_elective' => true])->assertOk()->assertExactJson(['data' => $data]);
        $this->getJson($path.'/'.$id)->assertOk()->assertExactJson(['data' => $data]);
        $this->assertEquals($teacherAssignment, DB::table('teacher_class_assignments')->sole());
    }

    public function test_scopes_records_to_year_and_grade_and_maps_the_database_unique_conflict(): void
    {
        config(['app.debug' => true]);
        $fixture = $this->academicFixture();
        $otherYear = DB::table('academic_years')->insertGetId(['name' => '2027/2028', 'start_date' => '2027-09-01', 'end_date' => '2028-06-30']);
        $otherGrade = DB::table('grade_levels')->insertGetId([
            'educational_stage_id' => $fixture['stage'], 'code' => 'G-2', 'name_ar' => 'صف آخر', 'level_order' => 2,
        ]);
        $path = $this->path($fixture['year'], $fixture['grade']);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $payload = ['subject_id' => $fixture['subject'], 'weekly_periods' => 32767];
        $id = $this->postJson($path, $payload)->assertCreated()->json('data.id');
        $this->postJson($path, $payload)->assertConflict()
            ->assertExactJson(['message' => 'The subject is already assigned to this grade and academic year.'])
            ->assertHeader('Cache-Control', 'no-store, private');
        foreach ([$this->path($otherYear, $fixture['grade']), $this->path($fixture['year'], $otherGrade)] as $otherPath) {
            $this->getJson($otherPath.'/'.$id)->assertNotFound();
            $this->patchJson($otherPath.'/'.$id, ['is_elective' => true])->assertNotFound();
            $this->getJson($otherPath)->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
            $this->postJson($otherPath, $payload)->assertCreated();
        }
        $this->assertDatabaseCount('curriculum_subjects', 3);
        $this->assertDatabaseHas('curriculum_subjects', ['id' => $id, 'weekly_periods' => 32767, 'is_elective' => false]);
    }

    public function test_preserves_read_access_to_history_and_refuses_writes_when_dependencies_are_ineligible(): void
    {
        $fixture = $this->academicFixture();
        $path = $this->path($fixture['year'], $fixture['grade']);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $payload = ['subject_id' => $fixture['subject']];
        $id = $this->postJson($path, $payload)->assertCreated()->json('data.id');
        $this->postJson($path, ['subject_id' => PHP_INT_MAX])->assertNotFound();
        $this->getJson($this->path($fixture['year'], PHP_INT_MAX))->assertNotFound();

        foreach ([
            ['academic_years', $fixture['year'], 'is_locked', true, 'The academic year is locked.'],
            ['educational_stages', $fixture['stage'], 'is_active', false, 'The educational stage is not eligible for curriculum changes.'],
            ['grade_levels', $fixture['grade'], 'is_active', false, 'The grade level is inactive.'],
            ['subjects', $fixture['subject'], 'is_active', false, 'The subject is inactive.'],
        ] as [$table, $parentId, $field, $value, $message]) {
            $parent = DB::table($table)->where('id', $parentId);
            $parent->update([$field => $value]);
            $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => $message]);
            $this->patchJson($path.'/'.$id, ['weekly_periods' => 3])->assertConflict()->assertExactJson(['message' => $message]);
            $this->getJson($path.'/'.$id)->assertOk()->assertJsonPath('data.weekly_periods', null);
            $parent->update([$field => ! $value]);
        }
        $this->assertDatabaseCount('curriculum_subjects', 1);
    }

    public function test_validates_json_and_protects_the_assignment_keys(): void
    {
        $path = $this->path(1, 1);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->post($path, ['subject_id' => 1])->assertStatus(415);
        $this->postJson($path, ['is_elective' => false])->assertUnprocessable()->assertJsonValidationErrors('subject_id');
        $this->postJson($path, ['subject_id' => '1', 'weekly_periods' => 0, 'is_elective' => 'false'])
            ->assertUnprocessable()->assertJsonValidationErrors(['subject_id', 'weekly_periods', 'is_elective']);
        $this->postJson($path, ['subject_id' => 1, 'weekly_periods' => ' '])
            ->assertUnprocessable()->assertJsonValidationErrors('weekly_periods');
        $this->patchJson($path.'/1', ['weekly_periods' => 32768])->assertUnprocessable()->assertJsonValidationErrors('weekly_periods');
        foreach (['academic_year_id', 'grade_level_id', 'subject_id', 'id', 'created_at', 'is_active', 'unknown'] as $field) {
            $this->patchJson($path.'/1', [$field => 1])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"subject_id":1,"\u0073ubject_id":2}')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertDatabaseCount('curriculum_subjects', 0);
    }

    private function academicFixture(): array
    {
        $year = DB::table('academic_years')->insertGetId(['name' => '2026/2027', 'start_date' => '2026-09-01', 'end_date' => '2027-06-30']);
        $stage = DB::table('educational_stages')->insertGetId(['code' => 'primary', 'name_ar' => 'مرحلة اختبار', 'display_order' => 1]);
        $grade = DB::table('grade_levels')->insertGetId(['educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'صف اختبار', 'level_order' => 1]);
        $subject = DB::table('subjects')->insertGetId(['code' => 'MATH', 'name_ar' => 'رياضيات']);

        return compact('year', 'stage', 'grade', 'subject');
    }

    private function path(int $year, int $grade): string
    {
        return "/api/academic/years/{$year}/grades/{$grade}/curriculum-subjects";
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'curriculum-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
