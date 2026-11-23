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

class SchoolTimetableTest extends PostgresSchemaInvariantTestCase
{
    private const VIEW = 'academic.timetables.view';

    private const MANAGE = 'academic.timetables.manage';

    public function test_routes_require_session_permissions_and_csrf(): void
    {
        $path = $this->termPath(1, 1).'/periods';
        $this->get($path)->assertUnauthorized();
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->postJson($path, ['period_number' => 1])->assertForbidden();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->getJson($path)->assertForbidden();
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
        $this->postJson($path, ['period_number' => 1])->assertStatus(419)->assertExactJson(['message' => 'CSRF token mismatch.']);
        $this->patchJson($this->termPath(1, 1).'/sections/1/timetable/1', ['weekday' => 1])->assertStatus(419);
    }

    public function test_period_validation_allows_adjacent_slots_and_rejects_duplicate_numbers_and_overlaps(): void
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $path = $this->termPath($year, $term).'/periods';
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $first = ['period_number' => 1, 'start_time' => '08:00', 'end_time' => '09:00'];
        $this->postJson($path, [...$first, 'end_time' => '08:00'])->assertUnprocessable()->assertJsonValidationErrors('end_time');
        $this->postJson($path, [...$first, 'start_time' => '7:00'])->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $this->postJson($path, $first + ['academic_term_id' => $term])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $id = $this->postJson($path, $first)->assertCreated()->json('data.id');
        $this->postJson($path, ['period_number' => 1, 'start_time' => '09:00', 'end_time' => '10:00'])->assertConflict()
            ->assertExactJson(['message' => 'That period number is already used in this term.']);
        $this->postJson($path, ['period_number' => 2, 'start_time' => '08:59', 'end_time' => '10:00'])->assertConflict()
            ->assertExactJson(['message' => 'School periods cannot overlap.']);
        $this->postJson($path, ['period_number' => 2, 'start_time' => '09:00', 'end_time' => '10:00'])->assertCreated();
        $this->patchJson($path.'/'.$id, ['end_time' => '09:01'])->assertConflict();
        $this->patchJson($path.'/'.$id, ['start_time' => '07:55'])->assertOk()->assertJsonPath('data.start_time', '07:55');
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.period_number', 1);
    }

    public function test_database_rejects_section_and_teacher_conflicts_but_allows_the_same_slot_in_a_later_term(): void
    {
        [$year, $term, $grade, $subject, $section, $teacher] = $this->timetableFixture();
        $later = $this->createAcademicTerm($year, ['term_order' => 3, 'start_date' => '2027-04-01', 'end_date' => '2027-06-30']);
        $otherSection = $this->createClassSection($year, $grade);
        $assignment = $this->assignment($year, $grade, $section, $subject, $teacher);
        $otherAssignment = $this->assignment($year, $grade, $otherSection, $subject, $teacher);
        $otherTeacher = $this->assignment($year, $grade, $section, $subject, $this->createTeacher());
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $period = $this->period($year, $term);
        $laterPeriod = $this->period($year, $later);
        $path = $this->lessonPath($year, $term, $section);
        $this->postJson($path, $this->lesson($period, $assignment))->assertCreated();
        $message = ['message' => 'The lesson overlaps another lesson for this section or teacher.'];
        $this->postJson($path, $this->lesson($period, $otherTeacher))->assertConflict()->assertExactJson($message);
        $this->postJson($this->lessonPath($year, $term, $otherSection), $this->lesson($period, $otherAssignment))
            ->assertConflict()->assertExactJson($message);
        $this->postJson($this->lessonPath($year, $later, $otherSection), $this->lesson($laterPeriod, $otherAssignment))->assertCreated();
        $this->assertDatabaseCount('weekly_timetable_entries', 2);
    }

    public function test_database_rejects_timetable_references_to_a_different_term_assignment(): void
    {
        [$year, $term, $grade, $subject, $section, $teacher] = $this->timetableFixture();
        $otherTerm = $this->createAcademicTerm($year, ['term_order' => 2]);
        $assignment = $this->assignment($year, $grade, $section, $subject, $teacher, ['academic_term_id' => $otherTerm]);
        $period = $this->period($year, $term);
        $context = DB::table('academic_terms')->find($term);
        $entry = [
            'academic_year_id' => $year, 'academic_term_id' => $term, 'class_section_id' => $section,
            'teacher_class_assignment_id' => $assignment, 'teacher_id' => $teacher, 'subject_id' => $subject,
            'school_period_id' => $period, 'weekday' => 2, 'start_time' => '08:00', 'end_time' => '09:00',
            'term_start_date' => $context->start_date, 'term_end_date' => $context->end_date,
        ];

        $this->assertCheckViolation(fn () => DB::table('weekly_timetable_entries')->insert($entry));
        $this->assertDatabaseCount('weekly_timetable_entries', 0);

        // The same insert succeeds when only the assignment's term is corrected.
        DB::table('teacher_class_assignments')->where('id', $assignment)->update(['academic_term_id' => $term, 'start_date' => $context->start_date]);
        $this->assertTrue(DB::table('weekly_timetable_entries')->insert($entry));
        $this->assertDatabaseCount('weekly_timetable_entries', 1);
    }

    public function test_lesson_updates_preserve_scope_and_reject_ineligible_assignments_and_used_period_changes(): void
    {
        [$year, $term, $grade, $subject, $section, $teacher] = $this->timetableFixture();
        $assignment = $this->assignment($year, $grade, $section, $subject, $teacher);
        $outside = $this->assignment($year, $grade, $section, $subject, $teacher, ['start_date' => '2026-12-01']);
        $otherTerm = $this->createAcademicTerm($year, ['term_order' => 2]);
        $wrongTerm = $this->assignment($year, $grade, $section, $subject, $teacher, ['academic_term_id' => $otherTerm]);
        $otherSection = $this->createClassSection($year, $grade);
        $wrongSection = $this->assignment($year, $grade, $otherSection, $subject, $teacher);
        $period = $this->period($year, $term);
        $path = $this->lessonPath($year, $term, $section);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $this->postJson($path, $this->lesson($period, $outside))->assertConflict();
        $this->postJson($path, $this->lesson($period, $wrongTerm))->assertConflict();
        $this->postJson($path, $this->lesson($period, $wrongSection))->assertNotFound();
        $this->postJson($path, [...$this->lesson($period, $assignment), 'weekday' => 8])->assertUnprocessable()->assertJsonValidationErrors('weekday');
        $entry = $this->postJson($path, $this->lesson($period, $assignment))->assertCreated()->json('data.id');
        $this->patchJson($path.'/'.$entry, ['weekday' => 3])->assertOk()->assertJsonPath('data.weekday', 3);
        $this->patchJson($path.'/'.$entry, ['teacher_id' => $teacher])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson($this->lessonPath($year, $term, $otherSection).'/'.$entry, ['weekday' => 4])->assertNotFound();
        $this->patchJson($this->termPath($year, $term).'/periods/'.$period, ['start_time' => '07:45'])->assertConflict();
        DB::table('academic_terms')->where('id', $term)->update(['is_locked' => true]);
        $this->patchJson($path.'/'.$entry, ['weekday' => 4])->assertConflict()->assertExactJson(['message' => 'The academic term is locked.']);
        $this->getJson($path)->assertOk()->assertJsonPath('data.0.weekday', 3);
        DB::table('academic_terms')->where('id', $term)->update(['is_locked' => false]);
        DB::table('academic_years')->where('id', $year)->update(['is_locked' => true]);
        $this->postJson($path, $this->lesson($period, $assignment))->assertConflict()->assertExactJson(['message' => 'The academic year is locked.']);
        $this->assertDatabaseCount('weekly_timetable_entries', 1);
    }

    public function test_concurrent_timetable_table_contention_returns_a_safe_conflict(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $name = 'timetable_contention';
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
            $other->statement('LOCK TABLE public.school_periods IN SHARE MODE NOWAIT');
            $year = $this->createAcademicYear();
            $term = $this->createAcademicTerm($year);
            $this->postJson($this->termPath($year, $term).'/periods', [
                'period_number' => 1, 'start_time' => '08:00', 'end_time' => '09:00',
            ])->assertConflict()->assertExactJson(['message' => 'The timetable conflicts with another change.']);
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }
        $this->assertDatabaseCount('school_periods', 0);
    }

    private function timetableFixture(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);

        return [$year, $term, $grade, $subject, $this->createClassSection($year, $grade), $this->createTeacher()];
    }

    private function assignment(int $year, int $grade, int $section, int $subject, int $teacher, array $overrides = []): int
    {
        // A term assignment starts inside its term unless the test says otherwise.
        if (isset($overrides['academic_term_id']) && ! isset($overrides['start_date'])) {
            $overrides['start_date'] = (string) DB::table('academic_terms')->where('id', $overrides['academic_term_id'])->value('start_date');
        }

        return DB::table('teacher_class_assignments')->insertGetId([
            'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $section,
            'subject_id' => $subject, 'teacher_id' => $teacher, 'start_date' => '2026-09-01', 'role_in_class' => 'co_teacher', ...$overrides,
        ]);
    }

    private function period(int $year, int $term, string $start = '08:00', string $end = '09:00'): int
    {
        return DB::table('school_periods')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'period_number' => 1, 'start_time' => $start, 'end_time' => $end,
        ]);
    }

    private function termPath(int $year, int $term): string
    {
        return "/api/academic/years/{$year}/terms/{$term}";
    }

    private function lessonPath(int $year, int $term, int $section): string
    {
        return $this->termPath($year, $term)."/sections/{$section}/timetable";
    }

    private function lesson(int $period, int $assignment): array
    {
        return ['weekday' => 2, 'school_period_id' => $period, 'teacher_class_assignment_id' => $assignment];
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'timetable-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
