<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class AttendanceExtensionsTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_lesson_attendance_corrections_are_listed_oldest_first(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.attendance.manage', 'academic.attendance.view'), 'web');
        $base = $this->base($w).'/attendance/2026-09-08';
        $this->postJson("$base/lessons/{$w['lesson']}", ['records' => [['student_id' => $w['student'], 'status' => 'present']]])->assertCreated();
        $record = DB::table('student_attendance_records')->value('id');

        $this->patchJson("$base/records/$record", ['status' => 'late'])->assertOk();
        $this->patchJson("$base/records/$record", ['status' => 'absent'])->assertOk();
        $this->patchJson("$base/records/$record", ['status' => 'absent'])->assertOk();

        $history = $this->getJson("$base/records/$record/corrections")->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame([['present', 'late'], ['late', 'absent']], array_map(fn (array $row): array => [$row['previous_status'], $row['new_status']], $history));
        $this->getJson("$base/records/9999999/corrections")->assertNotFound();
        $this->getJson("/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['otherSection']}/attendance/2026-09-08/records/$record/corrections")->assertNotFound();
        $this->getJson("$base/records/$record/corrections?limit=2")->assertUnprocessable();
    }

    public function test_only_the_assigned_teacher_or_a_school_wide_viewer_reads_the_history(): void
    {
        $w = $this->world();
        $owner = $this->userWithPermissions('academic.attendance.view_own', 'academic.attendance.manage_own');
        DB::table('teachers')->where('id', $w['teacher'])->update(['user_id' => $owner->id]);
        $this->actingAs($owner, 'web');
        $base = $this->base($w).'/attendance/2026-09-08';
        $this->postJson("$base/lessons/{$w['lesson']}", ['records' => [['student_id' => $w['student'], 'status' => 'present']]])->assertCreated();
        $record = DB::table('student_attendance_records')->value('id');
        $this->patchJson("$base/records/$record", ['status' => 'late'])->assertOk();

        $this->getJson("$base/records/$record/corrections")->assertOk()->assertJsonCount(1, 'data');

        $stranger = $this->userWithPermissions('academic.attendance.view_own');
        DB::table('teachers')->insert(['employee_number' => 'T-X', 'name_ar' => 'معلم', 'user_id' => $stranger->id]);
        $this->actingAs($stranger, 'web');
        $this->getJson("$base/records/$record/corrections")->assertForbidden();
        $this->actingAs($this->userWithPermissions('academic.marks.view'), 'web');
        $this->getJson("$base/records/$record/corrections")->assertForbidden();
    }

    public function test_attendance_requires_an_assignment_that_is_active_on_the_date(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.attendance.manage'), 'web');
        $base = $this->base($w).'/attendance/2026-09-08';
        // The database normally refuses to end an assignment under its lessons. This check is the second line of defence.
        DB::statement('ALTER TABLE public.teacher_class_assignments DISABLE TRIGGER trg_tca_timetable_coverage');
        DB::table('teacher_class_assignments')->where('id', $w['assignment'])->update(['is_active' => false]);

        $this->postJson("$base/lessons/{$w['lesson']}", ['records' => [['student_id' => $w['student'], 'status' => 'present']]])->assertConflict()
            ->assertExactJson(['message' => 'The teacher assignment is not active on this date.']);

        DB::table('teacher_class_assignments')->where('id', $w['assignment'])->update(['is_active' => true, 'end_date' => '2026-09-07']);
        $this->postJson("$base/lessons/{$w['lesson']}", ['records' => [['student_id' => $w['student'], 'status' => 'present']]])->assertConflict();
        $this->assertDatabaseCount('attendance_sessions', 0);
    }

    public function test_daily_attendance_is_recorded_corrected_and_audited(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.daily_attendance.manage', 'academic.daily_attendance.view'), 'web');
        $base = $this->base($w).'/daily-attendance/2026-09-08';

        $created = $this->postJson($base, ['records' => [['student_id' => $w['student'], 'status' => 'present']]])->assertCreated()
            ->assertJsonPath('data.0.status', 'present')->json('data.0');
        $this->postJson($base, ['records' => [['student_id' => $w['student'], 'status' => 'absent']]])->assertConflict()
            ->assertExactJson(['message' => 'Daily attendance is already recorded for one of these students on this date.']);
        $this->getJson($base)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.next_after_id', null);
        $this->getJson($this->base($w).'/daily-attendance/2026-09-09')->assertOk()->assertJsonCount(0, 'data');

        $this->patchJson("$base/records/{$created['id']}", ['status' => 'excused'])->assertOk()->assertJsonPath('data.status', 'excused');
        $this->patchJson("$base/records/{$created['id']}", ['status' => 'excused'])->assertOk();
        $this->getJson("$base/records/{$created['id']}/corrections")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.previous_status', 'present');
        $this->patchJson("$base/records/9999999", ['status' => 'late'])->assertNotFound();

        $this->assertThrowsSqlState(fn () => DB::table('daily_attendance_corrections')->update(['new_status' => 'late']), '23000', 'cannot be removed or overwritten');
        $this->assertThrowsSqlState(fn () => DB::table('daily_attendance_corrections')->delete(), '23000');
    }

    public function test_daily_attendance_respects_enrollment_calendar_and_locks(): void
    {
        $w = $this->world();
        $outsider = $this->createStudent();
        DB::table('school_holidays')->insert(['academic_year_id' => $w['year'], 'name_ar' => 'عطلة', 'start_date' => '2026-09-09', 'end_date' => '2026-09-09']);
        $this->actingAs($this->userWithPermissions('academic.daily_attendance.manage'), 'web');
        $base = $this->base($w).'/daily-attendance';
        $present = fn (int $student) => ['records' => [['student_id' => $student, 'status' => 'present']]];

        $this->postJson("$base/2026-09-08", $present($outsider))->assertConflict();
        $this->postJson("$base/2026-09-09", $present($w['student']))->assertConflict()->assertExactJson(['message' => 'The date is a school holiday.']);
        $this->postJson("$base/2020-01-01", $present($w['student']))->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->postJson("$base/2026-02-30", $present($w['student']))->assertUnprocessable();
        $this->postJson("$base/2026-09-08", ['records' => []])->assertUnprocessable();
        $this->postJson("$base/2026-09-08", ['records' => [['student_id' => $w['student'], 'status' => 'gone']]])->assertUnprocessable();

        DB::table('academic_terms')->where('id', $w['term'])->update(['is_locked' => true]);
        $this->postJson("$base/2026-09-08", $present($w['student']))->assertConflict()->assertExactJson(['message' => 'The academic year or term is locked.']);
        $this->assertDatabaseCount('daily_attendance_records', 0);
    }

    public function test_teachers_record_daily_attendance_only_for_their_own_sections(): void
    {
        $w = $this->world();
        $teacher = $this->userWithPermissions('academic.daily_attendance.view_own', 'academic.daily_attendance.manage_own');
        DB::table('teachers')->where('id', $w['teacher'])->update(['user_id' => $teacher->id]);
        $this->actingAs($teacher, 'web');
        $own = $this->base($w).'/daily-attendance/2026-09-08';
        $other = "/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['otherSection']}/daily-attendance/2026-09-08";

        $this->postJson($own, ['records' => [['student_id' => $w['student'], 'status' => 'late']]])->assertCreated();
        $this->getJson($own)->assertOk();
        $this->getJson($other)->assertForbidden();
        $this->postJson($other, ['records' => [['student_id' => $w['student'], 'status' => 'late']]])->assertForbidden();

        $this->actingAs($this->userWithPermissions('academic.attendance.manage'), 'web');
        $this->getJson($own)->assertForbidden();
    }

    public function test_section_and_student_summaries_count_both_sources_and_group_by_month(): void
    {
        $w = $this->world();
        $second = $this->createStudent();
        $this->createEnrollment($second, $w['year'], $w['grade'], $w['section']);
        $actor = $this->createUser();
        $this->daily($w, $w['student'], '2026-09-08', 'present', $actor);
        $this->daily($w, $w['student'], '2026-09-09', 'late', $actor);
        $this->daily($w, $w['student'], '2026-10-06', 'absent', $actor);
        $this->daily($w, $second, '2026-09-08', 'present', $actor);
        $this->actingAs($this->userWithPermissions('academic.attendance.view'), 'web');
        $section = "/api/academic/years/{$w['year']}/sections/{$w['section']}/attendance-summary";

        $rows = $this->getJson("$section?from=2026-09-01&to=2026-10-31")->assertOk()->assertJsonPath('meta.next_after_id', null)->json('data');
        $this->assertSame([(string) $w['student'], (string) $second], array_column($rows, 'student_id'));
        $this->assertSame(['present' => 1, 'absent' => 1, 'late' => 1, 'excused' => 0, 'total' => 3, 'attendance_rate' => '66.67'], array_diff_key($rows[0], ['student_id' => 1]));
        $this->assertSame('100.00', $rows[1]['attendance_rate']);

        $months = $this->getJson("$section?from=2026-09-01&to=2026-10-31&group=month")->assertOk()->json('data');
        $this->assertSame(['2026-09', '2026-10'], array_column($months, 'month'));
        $this->assertSame([3, 1], array_column($months, 'total'));

        $student = "/api/academic/students/{$w['student']}/attendance-summary";
        $this->getJson("$student?from=2026-09-01&to=2026-10-31")->assertOk()->assertJsonPath('data.total', 3)->assertJsonPath('data.late', 1);
        $this->getJson("$student?from=2026-09-01&to=2026-09-30&group=month")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.total', 2);
        $this->getJson("$student?from=2027-01-01&to=2027-01-31")->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.attendance_rate', null);
        // Lesson attendance is a separate source.
        $this->getJson("$student?from=2026-09-01&to=2026-10-31&source=lesson")->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_lesson_summaries_and_parameter_validation(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.attendance.view', 'academic.attendance.manage'), 'web');
        $this->postJson($this->base($w)."/attendance/2026-09-08/lessons/{$w['lesson']}", ['records' => [['student_id' => $w['student'], 'status' => 'excused']]])->assertCreated();
        $section = "/api/academic/years/{$w['year']}/sections/{$w['section']}/attendance-summary";

        $this->getJson("$section?from=2026-09-01&to=2026-09-30&source=lesson")->assertOk()->assertJsonPath('data.0.excused', 1)->assertJsonPath('data.0.attendance_rate', '0.00');
        foreach (['', 'from=2026-09-01', 'to=2026-09-01', 'from=2026-09-30&to=2026-09-01', 'from=2025-01-01&to=2026-12-31', 'from=2026-02-30&to=2026-03-01',
            'from=2026-09-01&to=2026-09-30&source=weekly', 'from=2026-09-01&to=2026-09-30&group=week', 'from=2026-09-01&to=2026-09-30&x=1'] as $query) {
            $this->getJson("$section?$query")->assertUnprocessable();
        }
        $this->getJson("/api/academic/years/{$w['year']}/sections/9999999/attendance-summary?from=2026-09-01&to=2026-09-30")->assertNotFound();
        $this->getJson('/api/academic/students/9999999/attendance-summary?from=2026-09-01&to=2026-09-30')->assertNotFound();

        $this->actingAs($this->userWithPermissions('academic.students.view'), 'web');
        $this->getJson("/api/academic/students/{$w['student']}/attendance-summary?from=2026-09-01&to=2026-09-30")->assertForbidden();
    }

    public function test_staff_attendance_covers_teachers_and_staff(): void
    {
        $teacher = $this->createTeacher();
        $member = DB::table('staff_members')->insertGetId(['employee_number' => 'S-1', 'name_ar' => 'موظف']);
        $this->actingAs($this->userWithPermissions('academic.staff_attendance.manage', 'academic.staff_attendance.view'), 'web');
        $path = '/api/academic/staff-attendance/2026-09-08';

        $created = $this->postJson($path, ['records' => [
            ['teacher_id' => $teacher, 'status' => 'present', 'check_in' => '07:45', 'check_out' => '14:30'],
            ['staff_member_id' => $member, 'status' => 'on_leave', 'notes' => 'annual leave'],
        ]])->assertCreated()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame('07:45', $created[0]['check_in']);

        $this->postJson($path, ['records' => [['teacher_id' => $teacher, 'status' => 'absent']]])->assertConflict()
            ->assertExactJson(['message' => 'Attendance is already recorded for one of these people on this date.']);
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("$path?kind=staff")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'on_leave');
        $this->getJson("$path?status=present")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("$path?kind=robot")->assertUnprocessable();

        $this->patchJson("$path/records/{$created[1]['id']}", ['status' => 'late', 'check_in' => '09:10', 'notes' => null])->assertOk()
            ->assertJsonPath('data.status', 'late')->assertJsonPath('data.check_in', '09:10')->assertJsonPath('data.notes', null);
        $this->patchJson("$path/records/{$created[0]['id']}", ['check_out' => '06:00'])->assertConflict()
            ->assertExactJson(['message' => 'The check-out time must not be earlier than the check-in time.']);
        $this->patchJson("$path/records/{$created[0]['id']}", ['check_in' => '25:00'])->assertUnprocessable();
        $this->patchJson("$path/records/9999999", ['status' => 'late'])->assertNotFound();
        $this->patchJson('/api/academic/staff-attendance/2026-09-09/records/'.$created[0]['id'], ['status' => 'late'])->assertNotFound();
    }

    public function test_staff_attendance_validates_people_dates_and_database_rules(): void
    {
        $teacher = $this->createTeacher();
        $retired = $this->createTeacher(null, ['is_active' => false]);
        $this->actingAs($this->userWithPermissions('academic.staff_attendance.manage'), 'web');
        $path = '/api/academic/staff-attendance/2026-09-08';

        foreach ([
            ['records' => []], ['records' => [['status' => 'present']]], ['records' => [['teacher_id' => $teacher, 'staff_member_id' => 1, 'status' => 'present']]],
            ['records' => [['teacher_id' => $teacher, 'status' => 'asleep']]], ['records' => [['teacher_id' => $teacher, 'status' => 'present'], ['teacher_id' => $teacher, 'status' => 'late']]],
            ['records' => [['teacher_id' => $teacher, 'status' => 'present', 'extra' => 1]]], ['records' => [['teacher_id' => '1', 'status' => 'present']]],
        ] as $body) {
            $this->postJson($path, $body)->assertUnprocessable();
        }
        $this->postJson($path, ['records' => [['teacher_id' => $retired, 'status' => 'present']]])->assertUnprocessable()->assertJsonValidationErrors('teacher_id');
        $this->postJson($path, ['records' => [['staff_member_id' => 9999999, 'status' => 'present']]])->assertUnprocessable()->assertJsonValidationErrors('staff_member_id');
        $this->postJson('/api/academic/staff-attendance/2099-01-01', ['records' => [['teacher_id' => $teacher, 'status' => 'present']]])->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->assertDatabaseCount('staff_attendance_records', 0);

        $this->assertCheckViolation(fn () => DB::table('staff_attendance_records')->insert(['attendance_date' => '2026-09-08', 'status' => 'present', 'recorded_by_user_id' => $this->createUser()]), 'chk_staff_attendance_subject');
        $this->assertCheckViolation(fn () => DB::table('staff_attendance_records')->insert([
            'teacher_id' => $teacher, 'staff_member_id' => 1, 'attendance_date' => '2026-09-08', 'status' => 'present', 'recorded_by_user_id' => $this->createUser(),
        ]), 'chk_staff_attendance_subject');

        $this->actingAs($this->userWithPermissions('academic.staff_attendance.view'), 'web');
        $this->postJson($path, ['records' => [['teacher_id' => $teacher, 'status' => 'present']]])->assertForbidden();
        $this->getJson($path)->assertOk();
        $this->actingAs($this->userWithPermissions('academic.attendance.view'), 'web');
        $this->getJson($path)->assertForbidden();
    }

    /** @return array<string, int> */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $teacher = $this->createTeacher();
        $assignment = $this->createTeacherAssignment($year, $grade, $section, $subject, $teacher);
        $student = $this->createStudent();
        $this->createEnrollment($student, $year, $grade, $section);

        return [
            'year' => $year, 'term' => $term, 'grade' => $grade, 'section' => $section, 'otherSection' => $this->createClassSection($year, $grade),
            'teacher' => $teacher, 'assignment' => $assignment, 'student' => $student,
            'lesson' => $this->createTimetableLesson($term, $assignment, $this->createSchoolPeriod($year, $term), 2),
        ];
    }

    private function base(array $w): string
    {
        return "/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['section']}";
    }

    private function daily(array $w, int $student, string $date, string $status, int $actor): void
    {
        $enrollment = DB::table('student_enrollments')->where('student_id', $student)->value('id');
        DB::table('daily_attendance_records')->insert([
            'academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'class_section_id' => $w['section'], 'student_enrollment_id' => $enrollment,
            'student_id' => $student, 'attendance_date' => $date, 'status' => $status, 'recorded_by_user_id' => $actor,
        ]);
    }
}
