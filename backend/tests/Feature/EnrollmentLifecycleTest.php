<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class EnrollmentLifecycleTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_withdrawal_closes_the_enrollment_and_follows_on_the_student(): void
    {
        $world = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.manage'), 'web');

        $this->postJson($this->action($world, 'withdraw'), ['end_date' => '2026-10-15', 'notes' => ' moved abroad '])->assertOk()
            ->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.end_date', '2026-10-15')->assertJsonPath('data.notes', 'moved abroad');

        $this->assertDatabaseHas('student_enrollments', ['id' => $world['enrollment'], 'status' => 'withdrawn', 'end_date' => '2026-10-15']);
        $this->assertSame('withdrawn', DB::table('students')->where('id', $world['student'])->value('status'));
        // A second withdrawal is not a valid transition.
        $this->postJson($this->action($world, 'withdraw'), ['end_date' => '2026-10-16'])->assertConflict();
    }

    public function test_withdrawal_dates_are_validated(): void
    {
        $world = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.manage'), 'web');
        $path = $this->action($world, 'withdraw');
        $yearEnd = (string) DB::table('academic_years')->where('id', $world['year'])->value('end_date');

        foreach ([['end_date' => '2026-08-31'], ['end_date' => '2099-01-01'], ['end_date' => '2026-9-1'], ['end_date' => 20261001], ['end_date' => '2026-02-30'], ['notes' => 'x'], [], ['end_date' => '2026-10-01', 'status' => 'active']] as $body) {
            $this->postJson($path, $body)->assertUnprocessable();
        }
        $this->postJson($path, ['end_date' => $yearEnd])->assertOk();
        $this->assertSame('active', DB::table('students')->where('id', $world['student'])->value('status') === 'withdrawn' ? 'active' : 'x');
    }

    public function test_withdrawal_cannot_precede_recorded_attendance(): void
    {
        $world = $this->world();
        $term = $this->createAcademicTerm($world['year']);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($world['year'], $world['grade'], $subject);
        $teacher = $this->createTeacher();
        $assignment = $this->createTeacherAssignment($world['year'], $world['grade'], $world['section'], $subject, $teacher);
        $period = $this->createSchoolPeriod($world['year'], $term);
        $lesson = $this->createTimetableLesson($term, $assignment, $period, 2);
        $admin = $this->userWithPermissions('academic.enrollments.manage', 'academic.attendance.manage');
        $this->actingAs($admin, 'web');
        $this->postJson("/api/academic/years/{$world['year']}/terms/$term/sections/{$world['section']}/attendance/2026-09-08/lessons/$lesson", [
            'records' => [['student_id' => $world['student'], 'status' => 'present']],
        ])->assertCreated();

        $this->postJson($this->action($world, 'withdraw'), ['end_date' => '2026-09-07'])->assertConflict()
            ->assertExactJson(['message' => 'The enrollment has attendance or marks after the withdrawal date.']);
        $this->assertSame('active', DB::table('student_enrollments')->where('id', $world['enrollment'])->value('status'));
        $this->postJson($this->action($world, 'withdraw'), ['end_date' => '2026-09-08'])->assertOk();
    }

    public function test_suspension_and_reinstatement_round_trip(): void
    {
        $world = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.manage'), 'web');

        $this->postJson($this->action($world, 'suspend'), [])->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame('suspended', DB::table('students')->where('id', $world['student'])->value('status'));
        $this->postJson($this->action($world, 'suspend'), [])->assertConflict();

        $this->postJson($this->action($world, 'reinstate'), ['notes' => 'returned'])->assertOk()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.end_date', null)->assertJsonPath('data.notes', 'returned');
        $this->assertSame('active', DB::table('students')->where('id', $world['student'])->value('status'));
        $this->postJson($this->action($world, 'reinstate'), [])->assertConflict();
    }

    public function test_a_withdrawn_student_can_be_reinstated_within_the_year(): void
    {
        $world = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.manage'), 'web');

        $this->postJson($this->action($world, 'withdraw'), ['end_date' => '2026-10-15'])->assertOk();
        $this->postJson($this->action($world, 'reinstate'), [])->assertOk()->assertJsonPath('data.end_date', null);
        $this->assertDatabaseHas('student_enrollments', ['id' => $world['enrollment'], 'status' => 'active', 'end_date' => null]);
    }

    public function test_reinstatement_respects_capacity_and_active_sections(): void
    {
        $world = $this->world();
        DB::table('class_sections')->where('id', $world['section'])->update(['capacity' => 1]);
        $this->actingAs($this->userWithPermissions('academic.enrollments.manage'), 'web');
        $this->postJson($this->action($world, 'suspend'), [])->assertOk();
        $other = $this->createStudent();
        $this->createEnrollment($other, $world['year'], $world['grade'], $world['section']);

        $this->postJson($this->action($world, 'reinstate'), [])->assertConflict()
            ->assertExactJson(['message' => 'The class section has reached capacity.']);

        DB::table('student_enrollments')->where('student_id', $other)->update(['status' => 'withdrawn', 'end_date' => '2026-10-01']);
        DB::table('class_sections')->where('id', $world['section'])->update(['is_active' => false]);
        $this->postJson($this->action($world, 'reinstate'), [])->assertConflict()->assertExactJson(['message' => 'The class section is inactive.']);
    }

    public function test_terminal_enrollments_and_locked_years_cannot_change(): void
    {
        $world = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.manage'), 'web');
        DB::table('student_enrollments')->where('id', $world['enrollment'])->update(['status' => 'promoted', 'end_date' => '2027-06-30']);

        foreach (['suspend' => [], 'reinstate' => [], 'withdraw' => ['end_date' => '2026-10-01']] as $action => $body) {
            $this->postJson($this->action($world, $action), $body)->assertConflict();
        }

        DB::table('student_enrollments')->where('id', $world['enrollment'])->update(['status' => 'active', 'end_date' => null]);
        DB::table('academic_years')->where('id', $world['year'])->update(['is_locked' => true]);
        foreach (['suspend' => [], 'withdraw' => ['end_date' => '2026-10-01']] as $action => $body) {
            $this->postJson($this->action($world, $action), $body)->assertConflict()->assertExactJson(['message' => 'The academic year is locked.']);
        }
        $this->assertSame('active', DB::table('students')->where('id', $world['student'])->value('status'));
    }

    public function test_lifecycle_actions_are_scoped_to_the_year_and_the_manage_permission(): void
    {
        $world = $this->world();
        $otherYear = $this->createAcademicYear();
        $this->actingAs($this->userWithPermissions('academic.enrollments.manage'), 'web');

        $this->postJson("/api/academic/years/$otherYear/enrollments/{$world['enrollment']}/suspend", [])->assertNotFound();
        $this->postJson("/api/academic/years/{$world['year']}/enrollments/9999999/suspend", [])->assertNotFound();
        $this->postJson("/api/academic/years/9999999/enrollments/{$world['enrollment']}/suspend", [])->assertNotFound();

        $this->actingAs($this->userWithPermissions('academic.enrollments.view'), 'web');
        foreach (['withdraw', 'suspend', 'reinstate'] as $action) {
            $this->postJson($this->action($world, $action), ['end_date' => '2026-10-01'])->assertForbidden();
        }
        $this->assertSame('active', DB::table('student_enrollments')->where('id', $world['enrollment'])->value('status'));
    }

    public function test_the_roster_lists_the_students_of_one_section(): void
    {
        $world = $this->world();
        $second = $this->createStudent(null, ['name_ar' => 'طالب ثان']);
        $this->createEnrollment($second, $world['year'], $world['grade'], $world['section'], ['status' => 'suspended']);
        $otherSection = $this->createClassSection($world['year'], $world['grade']);
        $this->createEnrollment($this->createStudent(), $world['year'], $world['grade'], $otherSection);
        $this->actingAs($this->userWithPermissions('academic.enrollments.view'), 'web');
        $base = "/api/academic/years/{$world['year']}/sections/{$world['section']}/roster";

        $rows = $this->getJson($base)->assertOk()->json('data');
        $this->assertSame([(string) $world['student']], array_column($rows, 'student_id'));
        $this->assertSame(['enrollment_id', 'student_id', 'student_number', 'name_ar', 'name_en', 'gender', 'status', 'enrollment_date', 'end_date'], array_keys($rows[0]));
        $this->assertSame([(string) $second], array_column($this->getJson($base.'?status=suspended')->assertOk()->json('data'), 'student_id'));
        $this->getJson($base.'?status=bogus')->assertUnprocessable();
        $this->getJson("/api/academic/years/{$world['year']}/sections/$otherSection/roster")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/academic/years/'.$this->createAcademicYear()."/sections/{$world['section']}/roster")->assertNotFound();

        $this->actingAs($this->userWithPermissions('academic.sections.view'), 'web');
        $this->getJson($base)->assertForbidden();
    }

    public function test_enrollments_can_be_filtered_and_new_types_are_accepted(): void
    {
        $world = $this->world();
        $otherGrade = $this->createGradeLevel($this->createEducationalStage());
        $otherSection = $this->createClassSection($world['year'], $otherGrade);
        $other = $this->createStudent();
        $this->createEnrollment($other, $world['year'], $otherGrade, $otherSection, ['status' => 'withdrawn', 'end_date' => '2026-10-01', 'enrollment_type' => 'repeater']);
        $this->actingAs($this->userWithPermissions('academic.enrollments.view', 'academic.enrollments.manage'), 'web');
        $base = "/api/academic/years/{$world['year']}/enrollments";
        $students = fn (string $query): array => array_column($this->getJson($base.$query)->assertOk()->json('data'), 'student_id');

        $this->assertSame([(string) $world['student'], (string) $other], $students(''));
        $this->assertSame([(string) $other], $students('?status=withdrawn'));
        $this->assertSame([(string) $other], $students('?enrollment_type=repeater'));
        $this->assertSame([(string) $world['student']], $students('?class_section_id='.$world['section']));
        $this->assertSame([(string) $other], $students('?grade_level_id='.$otherGrade));
        $this->assertSame([(string) $world['student']], $students('?student_id='.$world['student'].'&status=active'));
        foreach (['status=bogus', 'class_section_id=0', 'enrollment_type=transfer', 'status=active&status=withdrawn'] as $query) {
            $this->getJson($base.'?'.$query)->assertUnprocessable();
        }

        $newStudent = $this->createStudent();
        foreach (['transfer_external', 're_enrollment', 'repeater'] as $type) {
            $candidate = $this->createStudent();
            $this->postJson($base, [
                'student_id' => (string) $candidate, 'class_section_id' => (string) $world['section'], 'enrollment_date' => '2026-09-02', 'enrollment_type' => $type,
            ])->assertCreated()->assertJsonPath('data.enrollment_type', $type);
        }
        $this->postJson($base, [
            'student_id' => (string) $newStudent, 'class_section_id' => (string) $world['section'], 'enrollment_date' => '2026-09-02', 'enrollment_type' => 'transfer_internal',
        ])->assertUnprocessable();
    }

    /** @return array{year: int, grade: int, section: int, student: int, enrollment: int} */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $student = $this->createStudent();

        return [
            'year' => $year, 'grade' => $grade, 'section' => $section, 'student' => $student,
            'enrollment' => $this->createEnrollment($student, $year, $grade, $section),
        ];
    }

    private function action(array $world, string $action): string
    {
        return "/api/academic/years/{$world['year']}/enrollments/{$world['enrollment']}/$action";
    }
}
