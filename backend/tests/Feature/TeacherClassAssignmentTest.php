<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DatabaseSafetyGuard;
use Tests\Support\PostgresSchemaInvariantTestCase;

class TeacherClassAssignmentTest extends PostgresSchemaInvariantTestCase
{
    private const VIEW = 'academic.teacher_assignments.view';

    private const MANAGE = 'academic.teacher_assignments.manage';

    public function test_routes_require_session_permission_and_csrf(): void
    {
        $path = $this->path(1, 1);
        $payload = $this->payload(1, 1);
        $this->get($path)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->postJson($path, $payload)->assertUnauthorized();

        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]));
        $this->actingAs($admin, 'web');
        $this->get($path.'/1')->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->postJson($path, $payload)->assertForbidden();
        $this->patchJson($path.'/1', ['is_active' => false])->assertForbidden();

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
        $this->postJson($path, $payload)->assertStatus(419)->assertExactJson(['message' => 'CSRF token mismatch.']);
        $this->patchJson($path.'/1', ['is_active' => false])->assertStatus(419);
        $this->assertDatabaseCount('teacher_class_assignments', 0);
    }

    public function test_creates_scoped_assignments_and_uses_only_the_database_duplicate_key(): void
    {
        config(['app.debug' => true]);
        $fixture = $this->assignmentFixture();
        $path = $this->path($fixture['year'], $fixture['section']);
        $payload = $this->payload($fixture['teacher'], $fixture['subject']);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $this->getJson($path)->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
        $created = $this->postJson($path, $payload)->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        $id = $created->json('data.id');
        $this->assertIsInt($id);
        $data = [
            'id' => $id, 'academic_year_id' => $fixture['year'], 'grade_level_id' => $fixture['grade'], 'class_section_id' => $fixture['section'],
            ...$payload, 'academic_term_id' => null, 'role_in_class' => 'lead', 'end_date' => null, 'is_active' => true,
        ];
        $created->assertExactJson(['data' => $data]);
        $this->getJson($path.'/'.$id)->assertOk()->assertExactJson(['data' => $data]);
        $this->getJson($path)->assertOk()->assertExactJson(['data' => [$data], 'meta' => ['next_after_id' => null]]);
        $this->postJson($path, $payload + ['academic_term_id' => null])->assertConflict()
            ->assertExactJson(['message' => 'This teacher class assignment already exists.'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $colleague = $this->createTeacher();
        $this->postJson($path, [...$payload, 'teacher_id' => $colleague])->assertConflict()
            ->assertExactJson(['message' => 'The section already has an active lead teacher for this subject in those dates.']);
        $this->postJson($path, [...$payload, 'teacher_id' => $colleague, 'role_in_class' => 'co_teacher'])->assertCreated();
        $termPayload = $payload + ['academic_term_id' => $fixture['term'], 'role_in_class' => 'co_teacher'];
        $this->postJson($path, $termPayload)->assertCreated();
        $this->postJson($path, $termPayload)->assertConflict();
        $this->assertDatabaseCount('teacher_class_assignments', 3);
        $this->assertDatabaseCount('curriculum_subjects', 1);
    }

    public function test_checks_scope_curriculum_teacher_and_active_or_locked_dependencies(): void
    {
        $fixture = $this->assignmentFixture();
        $path = $this->path($fixture['year'], $fixture['section']);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $payload = $this->payload($fixture['teacher'], $fixture['subject']) + ['academic_term_id' => $fixture['term']];
        $otherYear = $this->createAcademicYear();
        $otherTerm = $this->createAcademicTerm($otherYear);
        $otherGrade = $this->createGradeLevel($fixture['stage'], ['level_order' => 2]);
        $otherSubject = $this->createSubject();
        $this->createCurriculumSubject($fixture['year'], $otherGrade, $otherSubject);

        $this->postJson($this->path($otherYear, $fixture['section']), $payload)->assertNotFound();
        $this->postJson($path, [...$payload, 'academic_term_id' => $otherTerm])->assertNotFound();
        $this->postJson($path, [...$payload, 'subject_id' => $otherSubject])->assertConflict()
            ->assertExactJson(['message' => 'The subject is not in the curriculum for this grade and academic year.']);
        $deleted = $this->createTeacher(overrides: ['deleted_at' => now()]);
        $this->postJson($path, [...$payload, 'teacher_id' => $deleted])->assertNotFound();

        foreach ([
            ['academic_years', $fixture['year'], 'is_locked', true, 'The academic year is locked.'],
            ['academic_terms', $fixture['term'], 'is_locked', true, 'The academic term is locked.'],
            ['class_sections', $fixture['section'], 'is_active', false, 'The class section is inactive.'],
            ['grade_levels', $fixture['grade'], 'is_active', false, 'The grade level is inactive.'],
            ['subjects', $fixture['subject'], 'is_active', false, 'The subject is inactive.'],
            ['teachers', $fixture['teacher'], 'is_active', false, 'The teacher is inactive.'],
        ] as [$table, $id, $field, $value, $message]) {
            $query = DB::table($table)->where('id', $id);
            $query->update([$field => $value]);
            $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => $message]);
            $query->update([$field => ! $value]);
        }
        $this->assertDatabaseCount('teacher_class_assignments', 0);
    }

    public function test_patch_preserves_history_and_allows_section_deactivation_only_after_the_assignment_ends(): void
    {
        $fixture = $this->assignmentFixture();
        $path = $this->path($fixture['year'], $fixture['section']);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE, 'academic.sections.manage'), 'web');
        $payload = $this->payload($fixture['teacher'], $fixture['subject']);
        $id = $this->postJson($path, $payload)->assertCreated()->json('data.id');
        $sectionPath = "/api/academic/years/{$fixture['year']}/sections/{$fixture['section']}";
        $this->patchJson($sectionPath, ['is_active' => false])->assertConflict();

        $path .= '/'.$id;
        $this->patchJson($path, ['end_date' => '2026-08-31'])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->patchJson($path, ['end_date' => '2026-10-01'])->assertOk()->assertJsonPath('data.end_date', '2026-10-01');
        $writes = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (str_starts_with($sql, 'update "public"."teacher_class_assignments"')) {
                $writes[] = $sql;
            }
        });
        $this->patchJson($path, ['end_date' => '2026-10-01', 'is_active' => true])->assertOk();
        $this->assertSame([], $writes);
        $this->patchJson($path, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertCount(1, $writes);
        $history = DB::table('teacher_class_assignments')->sole();
        $this->patchJson($path, ['is_active' => false])->assertOk();
        $this->patchJson($path, ['is_active' => true])->assertConflict();
        $this->patchJson($path, ['end_date' => null])->assertConflict();
        $this->assertEquals($history, DB::table('teacher_class_assignments')->sole());
        $this->patchJson($sectionPath, ['is_active' => false])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.end_date', '2026-10-01');
        $otherSection = $this->createClassSection($fixture['year'], $fixture['grade']);
        $this->getJson($this->path($fixture['year'], $otherSection).'/'.$id)->assertNotFound();
    }

    public function test_strictly_validates_payloads_and_rejects_identity_changes(): void
    {
        $path = $this->path(1, 1);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->post($path, $this->payload(1, 1))->assertStatus(415);
        $this->postJson($path, [
            'teacher_id' => '1', 'subject_id' => 0, 'academic_term_id' => ' ', 'role_in_class' => 'invalid', 'start_date' => '2026-02-29',
        ])->assertUnprocessable()->assertJsonValidationErrors('academic_term_id');
        $this->postJson($path, [
            'teacher_id' => '1', 'subject_id' => 0, 'role_in_class' => 'invalid', 'start_date' => '2026-02-29',
        ])->assertUnprocessable()->assertJsonValidationErrors(['teacher_id', 'subject_id', 'role_in_class', 'start_date']);
        foreach (['teacher_id', 'academic_year_id', 'grade_level_id', 'class_section_id', 'subject_id', 'academic_term_id', 'role_in_class', 'start_date', 'unknown'] as $field) {
            $this->patchJson($path.'/1', [$field => 1])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->patchJson($path.'/1', ['is_active' => 'false'])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->call('PATCH', $path.'/1', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"is_active":true,"\u0069s_active":false}')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertDatabaseCount('teacher_class_assignments', 0);
    }

    public function test_returns_a_safe_conflict_when_the_section_table_is_locked(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $name = 'teacher_assignment_contention';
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
            $other->statement('LOCK TABLE public.class_sections IN SHARE MODE NOWAIT');

            $this->postJson($this->path(1, 1), $this->payload(1, 1))->assertConflict()
                ->assertExactJson(['message' => 'The teacher class assignment conflicts with another change.'])
                ->assertHeader('Cache-Control', 'no-store, private');
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }
        $this->assertDatabaseCount('teacher_class_assignments', 0);
    }

    private function assignmentFixture(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $stage = $this->createEducationalStage(['code' => 'primary']);
        $grade = $this->createGradeLevel($stage);
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $teacher = $this->createTeacher();

        return compact('year', 'term', 'stage', 'grade', 'section', 'subject', 'teacher');
    }

    private function path(int $year, int $section): string
    {
        return "/api/academic/years/{$year}/sections/{$section}/teacher-assignments";
    }

    private function payload(int $teacher, int $subject): array
    {
        return ['teacher_id' => $teacher, 'subject_id' => $subject, 'start_date' => '2026-09-01'];
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'assignment-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
