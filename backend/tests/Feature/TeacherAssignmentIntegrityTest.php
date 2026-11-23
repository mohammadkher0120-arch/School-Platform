<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class TeacherAssignmentIntegrityTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_one_active_lead_per_section_and_subject_at_any_date(): void
    {
        $w = $this->world();

        $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher'], ['end_date' => '2026-12-31']);
        $other = $this->createTeacher();

        $this->assertThrowsSqlState(
            fn () => $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $other, ['start_date' => '2026-12-31']),
            '23P01', null, 'ex_tca_single_active_lead',
        );
        // The next day is free, and so are other roles, inactive leads and other subjects.
        $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $other, ['start_date' => '2027-01-01']);
        $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $other, ['role_in_class' => 'co_teacher']);
        $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $this->createTeacher(), ['is_active' => false]);
        $secondSubject = $this->createSubject();
        $this->createCurriculumSubject($w['year'], $w['grade'], $secondSubject);
        $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $secondSubject, $w['teacher']);
        $this->assertSame(5, DB::table('teacher_class_assignments')->count());
    }

    public function test_an_open_ended_lead_blocks_every_later_lead(): void
    {
        $w = $this->world();
        $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher']);

        $this->assertThrowsSqlState(
            fn () => $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $this->createTeacher(), ['start_date' => '2027-05-01']),
            '23P01',
        );
    }

    public function test_assignment_dates_must_stay_inside_the_year_or_term(): void
    {
        $w = $this->world();
        $term = $this->createAcademicTerm($w['year']);
        $termStart = (string) DB::table('academic_terms')->where('id', $term)->value('start_date');
        $termEnd = (string) DB::table('academic_terms')->where('id', $term)->value('end_date');

        $this->assertThrowsSqlState(fn () => $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher'], ['start_date' => '2025-01-01']), '23514');
        $this->assertThrowsSqlState(fn () => $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher'], ['end_date' => '2099-01-01']), '23514');
        $this->assertThrowsSqlState(
            fn () => $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher'], ['academic_term_id' => $term, 'start_date' => $termStart, 'end_date' => '2027-06-30']),
            '23514',
        );
        $id = $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher'], ['academic_term_id' => $term, 'start_date' => $termStart, 'end_date' => $termEnd]);
        $this->assertThrowsSqlState(fn () => DB::table('teacher_class_assignments')->where('id', $id)->update(['end_date' => '2099-01-01']), '23514');
    }

    public function test_an_assignment_cannot_shrink_below_its_scheduled_lessons(): void
    {
        $w = $this->world();
        $term = $this->createAcademicTerm($w['year']);
        $termRow = DB::table('academic_terms')->find($term);
        $assignment = $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher'], ['academic_term_id' => $term, 'start_date' => $termRow->start_date, 'end_date' => $termRow->end_date]);
        $period = $this->createSchoolPeriod($w['year'], $term);
        $this->createTimetableLesson($term, $assignment, $period, 2);
        $update = fn (array $values) => fn () => DB::table('teacher_class_assignments')->where('id', $assignment)->update($values);

        $this->assertThrowsSqlState($update(['end_date' => (string) date('Y-m-d', strtotime($termRow->end_date.' -21 days'))]), '23514', 'leave scheduled lessons uncovered');
        $this->assertThrowsSqlState($update(['is_active' => false]), '23514', 'leave scheduled lessons uncovered');
        $this->assertThrowsSqlState($update(['start_date' => (string) date('Y-m-d', strtotime($termRow->start_date.' +20 days'))]), '23514', 'leave scheduled lessons uncovered');
        $other = $this->createAcademicTerm($w['year'], ['term_order' => 2]);
        $this->assertThrowsSqlState($update(['academic_term_id' => $other]), '23514');

        // Harmless edits remain possible.
        $this->assertSame(1, $update(['role_in_class' => 'lead'])());
        $this->assertSame(1, DB::table('teacher_class_assignments')->where('id', $assignment)->where('is_active', true)->count());
    }

    public function test_the_assignment_api_validates_dates_and_reports_conflicts(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.teacher_assignments.manage', 'academic.teacher_assignments.view'), 'web');
        $path = "/api/academic/years/{$w['year']}/sections/{$w['section']}/teacher-assignments";
        $payload = ['teacher_id' => $w['teacher'], 'subject_id' => $w['subject'], 'start_date' => '2026-09-01'];

        $this->postJson($path, [...$payload, 'start_date' => '2025-09-01'])->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $this->postJson($path, [...$payload, 'end_date' => '2099-06-30'])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->postJson($path, [...$payload, 'end_date' => '2026-12-20'])->assertCreated();
        $this->postJson($path, [...$payload, 'teacher_id' => $this->createTeacher(), 'start_date' => '2026-12-20'])->assertConflict()
            ->assertExactJson(['message' => 'The section already has an active lead teacher for this subject in those dates.']);
        $this->postJson($path, [...$payload, 'teacher_id' => $this->createTeacher(), 'start_date' => '2026-12-21'])->assertCreated();
    }

    public function test_the_assignment_api_protects_scheduled_lessons(): void
    {
        $w = $this->world();
        $term = $this->createAcademicTerm($w['year']);
        $termRow = DB::table('academic_terms')->find($term);
        $assignment = $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher'], ['academic_term_id' => $term, 'start_date' => $termRow->start_date]);
        $this->createTimetableLesson($term, $assignment, $this->createSchoolPeriod($w['year'], $term), 2);
        $this->actingAs($this->userWithPermissions('academic.teacher_assignments.manage'), 'web');
        $path = "/api/academic/years/{$w['year']}/sections/{$w['section']}/teacher-assignments/$assignment";
        $message = ['message' => 'The change would leave scheduled lessons without a covering assignment.'];

        $this->patchJson($path, ['is_active' => false])->assertConflict()->assertExactJson($message);
        $this->patchJson($path, ['end_date' => date('Y-m-d', strtotime($termRow->end_date.' -30 days'))])->assertConflict()->assertExactJson($message);
        $this->patchJson($path, ['end_date' => $termRow->end_date])->assertOk();
        $this->assertTrue((bool) DB::table('teacher_class_assignments')->where('id', $assignment)->value('is_active'));
    }

    public function test_a_teacher_lists_their_own_assignments(): void
    {
        $w = $this->world();
        $other = $this->createTeacher();
        $first = $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher']);
        $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $other, ['role_in_class' => 'co_teacher']);
        $inactive = $this->createTeacherAssignment($w['year'], $w['grade'], $w['section'], $w['subject'], $w['teacher'], ['role_in_class' => 'assistant', 'is_active' => false]);
        $this->actingAs($this->userWithPermissions('academic.teacher_assignments.view'), 'web');
        $path = "/api/academic/teachers/{$w['teacher']}/assignments";
        $ids = fn (string $query): array => array_column($this->getJson($path.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$first, $inactive], $ids(''));
        $this->assertSame([$inactive], $ids('?is_active=false'));
        $this->assertSame([$first, $inactive], $ids('?academic_year_id='.$w['year']));
        $this->assertSame([], $ids('?academic_year_id='.$this->createAcademicYear()));
        $this->getJson($path.'?is_active=maybe')->assertUnprocessable();
        $this->getJson('/api/academic/teachers/9999999/assignments')->assertNotFound();

        $this->actingAs($this->userWithPermissions('academic.teachers.view'), 'web');
        $this->getJson($path)->assertForbidden();
    }

    /** @return array{year: int, grade: int, section: int, subject: int, teacher: int} */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);

        return [
            'year' => $year, 'grade' => $grade, 'section' => $this->createClassSection($year, $grade),
            'subject' => $subject, 'teacher' => $this->createTeacher(),
        ];
    }
}
