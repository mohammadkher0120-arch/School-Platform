<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PostgresSchemaInvariantTestCase;

class StudentAttendanceTest extends PostgresSchemaInvariantTestCase
{
    private const VIEW = 'academic.attendance.view';

    private const MANAGE = 'academic.attendance.manage';

    public function test_routes_require_a_session_explicit_permissions_and_csrf(): void
    {
        $path = '/api/academic/years/1/terms/1/sections/1/attendance/2026-09-08';
        $payload = ['records' => [['student_id' => 1, 'status' => 'present']]];
        $this->get($path)->assertUnauthorized();
        $this->postJson($path.'/lessons/1', $payload)->assertUnauthorized();
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->postJson($path.'/lessons/1', $payload)->assertForbidden();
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
        $this->postJson($path.'/lessons/1', $payload)->assertStatus(419);
        $this->patchJson($path.'/records/1', ['status' => 'late'])->assertStatus(419);
    }

    public function test_batch_is_atomic_and_only_explicit_records_are_written(): void
    {
        $context = $this->fixture();
        [$student] = $this->enroll($context);
        [$other] = $this->enroll($context);
        [$unrecorded] = $this->enroll($context);
        $path = $this->path($context, '2026-09-08');
        $lesson = $this->lesson($context);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $this->postJson($path.'/lessons/'.$lesson, $this->records($student, PHP_INT_MAX))->assertConflict();
        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->assertDatabaseCount('student_attendance_records', 0);
        $this->postJson($path.'/lessons/'.$lesson, $this->records($student, $student))->assertUnprocessable();
        $this->postJson($path.'/lessons/'.$lesson, ['records' => [['student_id' => $student, 'status' => 'unknown']]])
            ->assertUnprocessable()->assertJsonValidationErrors('records.0.status');
        $this->postJson($this->path($context, '2026-09-09').'/lessons/'.$lesson, $this->records($student))->assertConflict();

        $this->postJson($path.'/lessons/'.$lesson, $this->records($student, $other))->assertCreated()
            ->assertJsonCount(2, 'data.records')->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($path.'/lessons/'.$lesson, $this->records($student, $unrecorded))->assertConflict();
        $this->assertDatabaseCount('student_attendance_records', 2);
        $this->assertDatabaseMissing('student_attendance_records', ['student_id' => $unrecorded]);
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data.0.records')
            ->assertJsonMissingPath('data.0.records.0.name_ar');
    }

    public function test_transfer_date_belongs_only_to_destination_and_prior_attendance_uses_the_source(): void
    {
        $context = $this->fixture();
        [$student, $source] = $this->enroll($context);
        $destination = $this->createClassSection($context['year'], $context['grade']);
        $monday = $this->lesson($context, weekday: 1);
        $sourceTuesday = $this->lesson($context);
        $destinationTuesday = $this->lesson($context, section: $destination);
        $this->actingAs($this->userWithPermissions(self::MANAGE, 'academic.enrollments.manage'), 'web');

        $this->postJson($this->transferPath($context, $source), [
            'to_class_section_id' => (string) $destination, 'transfer_date' => '2026-09-08',
        ])->assertCreated();
        $this->postJson($this->path($context, '2026-09-07').'/lessons/'.$monday, $this->records($student))->assertCreated();
        $this->postJson($this->path($context, '2026-09-08').'/lessons/'.$sourceTuesday, $this->records($student))->assertConflict();
        $this->postJson($this->path($context, '2026-09-08', $destination).'/lessons/'.$destinationTuesday, $this->records($student))->assertCreated();
        $this->assertDatabaseHas('student_attendance_records', ['student_enrollment_id' => $source, 'class_section_id' => $context['section']]);
        $this->assertDatabaseHas('student_attendance_records', ['student_id' => $student, 'class_section_id' => $destination]);
        $this->assertDatabaseCount('student_attendance_records', 2);
    }

    public function test_transfer_that_would_invalidate_attendance_returns_conflict_and_rolls_back(): void
    {
        $context = $this->fixture();
        [$student, $enrollment] = $this->enroll($context);
        $destination = $this->createClassSection($context['year'], $context['grade']);
        $lesson = $this->lesson($context);
        $this->actingAs($this->userWithPermissions(self::MANAGE, 'academic.enrollments.manage'), 'web');
        $this->postJson($this->path($context, '2026-09-08').'/lessons/'.$lesson, $this->records($student))->assertCreated();
        $before = DB::table('student_enrollments')->find($enrollment);
        $path = $this->transferPath($context, $enrollment);
        foreach (['2026-09-07', '2026-09-08'] as $date) {
            $this->postJson($path, ['to_class_section_id' => (string) $destination, 'transfer_date' => $date])
                ->assertConflict()->assertExactJson(['message' => 'The transfer conflicts with existing attendance.']);
        }
        $this->assertEquals($before, DB::table('student_enrollments')->find($enrollment));
        $this->assertDatabaseCount('student_enrollments', 1);
        $this->assertDatabaseCount('student_section_transfers', 0);
        $this->postJson($path, ['to_class_section_id' => (string) $destination, 'transfer_date' => '2026-09-09'])->assertCreated();
        $this->assertDatabaseHas('student_attendance_records', ['student_enrollment_id' => $enrollment, 'status' => 'present']);
    }

    public function test_corrections_keep_history_and_recorded_sessions_keep_their_original_schedule(): void
    {
        $context = $this->fixture();
        [$student] = $this->enroll($context);
        $lesson = $this->lesson($context);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $path = $this->path($context, '2026-09-08');
        $record = $this->postJson($path.'/lessons/'.$lesson, $this->records($student))->assertCreated()->json('data.records.0.id');
        DB::table('weekly_timetable_entries')->where('id', $lesson)->update(['weekday' => 3]);
        $correction = $path.'/records/'.$record;
        $this->patchJson($correction, ['status' => 'excused'])->assertOk()->assertJsonPath('data.status', 'excused');
        $this->patchJson($correction, ['status' => 'excused'])->assertOk();
        $this->assertDatabaseCount('student_attendance_corrections', 1);
        $this->assertDatabaseHas('student_attendance_corrections', [
            'attendance_record_id' => $record, 'previous_status' => 'present', 'new_status' => 'excused',
        ]);
        DB::table('academic_terms')->where('id', $context['term'])->update(['is_locked' => true]);
        $this->patchJson($correction, ['status' => 'absent'])->assertConflict();
        $this->getJson($path)->assertOk()->assertJsonPath('data.0.attendance_date', '2026-09-08')
            ->assertJsonPath('data.0.start_time', '08:00')->assertJsonPath('data.0.records.0.status', 'excused');
    }

    public function test_correction_history_is_append_only_and_sessions_must_match_their_timetable_lesson(): void
    {
        $context = $this->fixture();
        [$student] = $this->enroll($context);
        $lesson = $this->lesson($context);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $path = $this->path($context, '2026-09-08');
        $record = $this->postJson($path.'/lessons/'.$lesson, $this->records($student))->assertCreated()->json('data.records.0.id');
        $this->patchJson($path.'/records/'.$record, ['status' => 'late'])->assertOk();

        $this->assertTriggerViolation(fn () => DB::table('student_attendance_corrections')->update(['new_status' => 'absent']));
        $this->assertTriggerViolation(fn () => DB::table('student_attendance_corrections')->delete());
        $this->assertTriggerViolation(fn () => DB::statement('TRUNCATE TABLE student_attendance_corrections'));

        $session = (array) DB::table('attendance_sessions')->first();
        unset($session['id']);
        $session['attendance_date'] = '2026-09-15';
        $this->assertForeignKeyViolation(
            fn () => DB::table('attendance_sessions')->insert([...$session, 'teacher_id' => $this->createTeacher()]),
            'fk_attendance_session_lesson',
        );
        $this->assertForeignKeyViolation(
            fn () => DB::table('attendance_sessions')->insert([...$session, 'start_time' => '08:05']),
            'fk_attendance_session_lesson',
        );
        DB::table('attendance_sessions')->insert($session);
        $this->assertDatabaseCount('attendance_sessions', 2);
    }

    private function fixture(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $period = DB::table('school_periods')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'period_number' => 1,
            'start_time' => '08:00', 'end_time' => '09:00',
        ]);

        return compact('year', 'term', 'grade', 'section', 'subject', 'period');
    }

    private function enroll(array $context): array
    {
        $student = $this->createStudent();
        $enrollment = DB::table('student_enrollments')->insertGetId([
            'student_id' => $student, 'academic_year_id' => $context['year'], 'grade_level_id' => $context['grade'],
            'class_section_id' => $context['section'], 'enrollment_date' => '2026-09-01', 'enrollment_type' => 'regular',
        ]);

        return [$student, $enrollment];
    }

    private function lesson(array $context, int $weekday = 2, ?int $section = null): int
    {
        $section ??= $context['section'];
        $teacher = $this->createTeacher();
        $term = DB::table('academic_terms')->find($context['term']);
        $assignment = DB::table('teacher_class_assignments')->insertGetId([
            'academic_year_id' => $context['year'], 'grade_level_id' => $context['grade'], 'class_section_id' => $section,
            'subject_id' => $context['subject'], 'teacher_id' => $teacher, 'start_date' => '2026-09-01', 'role_in_class' => 'co_teacher',
        ]);

        return DB::table('weekly_timetable_entries')->insertGetId([
            'academic_year_id' => $context['year'], 'academic_term_id' => $context['term'], 'class_section_id' => $section,
            'teacher_class_assignment_id' => $assignment, 'teacher_id' => $teacher, 'subject_id' => $context['subject'],
            'school_period_id' => $context['period'], 'weekday' => $weekday, 'start_time' => '08:00', 'end_time' => '09:00',
            'term_start_date' => $term->start_date, 'term_end_date' => $term->end_date,
        ]);
    }

    private function path(array $context, string $date, ?int $section = null): string
    {
        $section ??= $context['section'];

        return "/api/academic/years/{$context['year']}/terms/{$context['term']}/sections/{$section}/attendance/{$date}";
    }

    private function transferPath(array $context, int $enrollment): string
    {
        return "/api/academic/years/{$context['year']}/enrollments/{$enrollment}/transfer";
    }

    private function records(int ...$students): array
    {
        return ['records' => array_map(fn (int $student): array => ['student_id' => $student, 'status' => 'present'], $students)];
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'attendance-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
