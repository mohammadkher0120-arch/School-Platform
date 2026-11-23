<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class TimetableToolsTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_lessons_use_the_home_room_and_a_room_hosts_one_lesson_at_a_time(): void
    {
        $w = $this->world();
        $room = DB::table('rooms')->insertGetId(['code' => 'R-1', 'name_ar' => 'غرفة']);
        DB::table('class_sections')->where('id', $w['section'])->update(['room_id' => $room]);
        $otherAssignment = $this->createTeacherAssignment($w['year'], $w['grade'], $w['otherSection'], $w['subject'], $this->createTeacher());
        $this->actingAs($this->userWithPermissions('academic.timetables.manage'), 'web');

        $lesson = $this->postJson($this->lessons($w, $w['section']), ['weekday' => 2, 'school_period_id' => $w['period'], 'teacher_class_assignment_id' => $w['assignment']])
            ->assertCreated()->assertJsonPath('data.room_id', $room)->json('data.id');

        // The other section wants the same room in the same slot.
        $this->postJson($this->lessons($w, $w['otherSection']), ['weekday' => 2, 'school_period_id' => $w['period'], 'teacher_class_assignment_id' => $otherAssignment, 'room_id' => $room])
            ->assertConflict()->assertExactJson(['message' => 'The room is already booked for another lesson at that time.']);
        $this->postJson($this->lessons($w, $w['otherSection']), ['weekday' => 2, 'school_period_id' => $w['period'], 'teacher_class_assignment_id' => $otherAssignment, 'room_id' => null])
            ->assertCreated()->assertJsonPath('data.room_id', null);
        $this->postJson($this->lessons($w, $w['otherSection']), ['weekday' => 3, 'school_period_id' => $w['period'], 'teacher_class_assignment_id' => $otherAssignment, 'room_id' => $room])
            ->assertCreated();

        $this->patchJson($this->lessons($w, $w['section']).'/'.$lesson, ['room_id' => null])->assertOk()->assertJsonPath('data.room_id', null);
        $this->patchJson($this->lessons($w, $w['section']).'/'.$lesson, ['room_id' => 9999999])->assertConflict()
            ->assertExactJson(['message' => 'The room is inactive or does not exist.']);
        $this->assertSame(3, DB::table('weekly_timetable_entries')->count());
    }

    public function test_the_room_exclusion_constraint_allows_other_slots_and_unassigned_lessons(): void
    {
        $w = $this->world();
        $room = DB::table('rooms')->insertGetId(['code' => 'R-1', 'name_ar' => 'غرفة']);
        $otherAssignment = $this->createTeacherAssignment($w['year'], $w['grade'], $w['otherSection'], $w['subject'], $this->createTeacher());
        $this->createTimetableLesson($w['term'], $w['assignment'], $w['period'], 2, ['room_id' => $room]);

        $this->assertThrowsSqlState(fn () => $this->createTimetableLesson($w['term'], $otherAssignment, $w['period'], 2, ['room_id' => $room]), '23P01', null, 'ex_timetable_room_slot');
        $this->createTimetableLesson($w['term'], $otherAssignment, $w['period'], 3, ['room_id' => $room]);
        $this->createTimetableLesson($w['term'], $otherAssignment, $w['period'], 2);
        $this->assertSame(3, DB::table('weekly_timetable_entries')->count());
    }

    public function test_a_subject_cannot_exceed_its_weekly_periods(): void
    {
        $w = $this->world();
        DB::table('curriculum_subjects')->where(['academic_year_id' => $w['year'], 'subject_id' => $w['subject']])->update(['weekly_periods' => 2]);
        $second = $this->createSchoolPeriod($w['year'], $w['term'], 2, '09:00', '10:00');
        $third = $this->createSchoolPeriod($w['year'], $w['term'], 3, '10:00', '11:00');
        $this->actingAs($this->userWithPermissions('academic.timetables.manage'), 'web');
        $path = $this->lessons($w, $w['section']);

        $first = $this->postJson($path, ['weekday' => 2, 'school_period_id' => $w['period'], 'teacher_class_assignment_id' => $w['assignment']])->assertCreated()->json('data.id');
        $this->postJson($path, ['weekday' => 2, 'school_period_id' => $second, 'teacher_class_assignment_id' => $w['assignment']])->assertCreated();
        $this->postJson($path, ['weekday' => 2, 'school_period_id' => $third, 'teacher_class_assignment_id' => $w['assignment']])->assertConflict()
            ->assertExactJson(['message' => 'The subject already has all of its weekly periods scheduled.']);
        // Moving an existing lesson never counts against the quota.
        $this->patchJson("$path/$first", ['weekday' => 4])->assertOk();

        DB::table('curriculum_subjects')->where(['academic_year_id' => $w['year'], 'subject_id' => $w['subject']])->update(['weekly_periods' => null]);
        $this->postJson($path, ['weekday' => 3, 'school_period_id' => $third, 'teacher_class_assignment_id' => $w['assignment']])->assertCreated();
    }

    public function test_lessons_and_periods_are_deleted_only_when_unused(): void
    {
        $w = $this->world();
        $lesson = $this->createTimetableLesson($w['term'], $w['assignment'], $w['period'], 2);
        $spare = $this->createSchoolPeriod($w['year'], $w['term'], 2, '09:00', '10:00');
        $student = $this->createStudent();
        $this->createEnrollment($student, $w['year'], $w['grade'], $w['section']);
        $this->actingAs($this->userWithPermissions('academic.timetables.manage', 'academic.attendance.manage'), 'web');
        $term = "/api/academic/years/{$w['year']}/terms/{$w['term']}";

        $this->deleteJson("$term/periods/{$w['period']}")->assertConflict()->assertExactJson(['message' => 'A scheduled school period cannot be deleted.']);
        $this->deleteJson("$term/periods/$spare")->assertOk();
        $this->assertDatabaseMissing('school_periods', ['id' => $spare]);

        $this->postJson("$term/sections/{$w['section']}/attendance/2026-09-08/lessons/$lesson", ['records' => [['student_id' => $student, 'status' => 'present']]])->assertCreated();
        $this->deleteJson($this->lessons($w, $w['section']).'/'.$lesson)->assertConflict()
            ->assertExactJson(['message' => 'The lesson has recorded attendance and cannot be deleted.']);

        $free = $this->createTimetableLesson($w['term'], $w['assignment'], $w['period'], 3);
        $this->deleteJson($this->lessons($w, $w['otherSection']).'/'.$free)->assertNotFound();
        $this->deleteJson($this->lessons($w, $w['section']).'/'.$free)->assertOk();
        $this->deleteJson($this->lessons($w, $w['section']).'/'.$free)->assertNotFound();
        $this->deleteJson("$term/periods/9999999")->assertNotFound();

        DB::table('academic_terms')->where('id', $w['term'])->update(['is_locked' => true]);
        $this->deleteJson($this->lessons($w, $w['section']).'/'.$lesson)->assertConflict()->assertExactJson(['message' => 'The academic term is locked.']);
        $this->assertDatabaseHas('weekly_timetable_entries', ['id' => $lesson]);
    }

    public function test_school_and_teacher_views(): void
    {
        $w = $this->world();
        $otherTeacher = $this->createTeacher();
        $otherAssignment = $this->createTeacherAssignment($w['year'], $w['grade'], $w['otherSection'], $w['subject'], $otherTeacher);
        $mine = $this->createTimetableLesson($w['term'], $w['assignment'], $w['period'], 2);
        $theirs = $this->createTimetableLesson($w['term'], $otherAssignment, $w['period'], 3);
        $term = "/api/academic/years/{$w['year']}/terms/{$w['term']}";

        $this->actingAs($this->userWithPermissions('academic.timetables.view'), 'web');
        $ids = fn (string $query): array => array_column($this->getJson("$term/timetable$query")->assertOk()->json('data'), 'id');
        $this->assertSame([(string) $mine, (string) $theirs], $ids(''));
        $this->assertSame([(string) $theirs], $ids('?weekday=3'));
        $this->assertSame([(string) $mine], $ids('?teacher_id='.$w['teacher']));
        $this->assertSame([(string) $theirs], $ids('?class_section_id='.$w['otherSection']));
        $this->getJson("$term/timetable?weekday=9")->assertUnprocessable();
        $this->getJson("$term/timetable")->assertJsonPath('data.0.period_number', 1)->assertJsonPath('data.0.start_time', '08:00');
        $this->getJson("$term/teachers/{$w['teacher']}/timetable")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $mine);
        $this->getJson("$term/teachers/9999999/timetable")->assertNotFound();
        $this->getJson("/api/academic/years/{$w['year']}/terms/9999999/timetable")->assertNotFound();

        // A teacher with the own-scope permission sees only their own schedule.
        $account = $this->userWithPermissions('academic.timetables.view_own');
        DB::table('teachers')->where('id', $w['teacher'])->update(['user_id' => $account->id]);
        $this->actingAs($account, 'web');
        $this->getJson("$term/teachers/{$w['teacher']}/timetable")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("$term/teachers/$otherTeacher/timetable")->assertForbidden();
        $this->getJson("$term/timetable")->assertForbidden();

        $this->actingAs($this->userWithPermissions('academic.attendance.view'), 'web');
        $this->getJson("$term/teachers/{$w['teacher']}/timetable")->assertForbidden();
    }

    public function test_a_timetable_is_copied_to_another_term(): void
    {
        $w = $this->world();
        $later = $this->createAcademicTerm($w['year'], ['term_order' => 2]);
        $room = DB::table('rooms')->insertGetId(['code' => 'R-1', 'name_ar' => 'غرفة']);
        $this->createTimetableLesson($w['term'], $w['assignment'], $w['period'], 2, ['room_id' => $room]);
        $this->createTimetableLesson($w['term'], $w['assignment'], $w['period'], 4);
        $this->actingAs($this->userWithPermissions('academic.timetables.manage'), 'web');
        $target = "/api/academic/years/{$w['year']}/terms/$later/timetable/copy";

        $this->postJson($target, ['source_term_id' => (string) $w['term']])->assertCreated()
            ->assertJsonPath('data.copied_periods', 1)->assertJsonPath('data.copied_lessons', 2)->assertJsonPath('data.skipped', []);
        $copied = DB::table('weekly_timetable_entries')->where('academic_term_id', $later)->orderBy('weekday')->get();
        $this->assertCount(2, $copied);
        $this->assertSame($room, (int) $copied[0]->room_id);
        $termRow = DB::table('academic_terms')->find($later);
        $this->assertSame($termRow->start_date, $copied[0]->term_start_date);
        $this->assertSame(1, DB::table('school_periods')->where('academic_term_id', $later)->count());

        // The target now has lessons, so a second copy is refused without changing anything.
        $this->postJson($target, ['source_term_id' => (string) $w['term']])->assertConflict()
            ->assertExactJson(['message' => 'The target term already has lessons for the selected sections.']);
        $this->assertSame(2, DB::table('weekly_timetable_entries')->where('academic_term_id', $later)->count());
    }

    public function test_the_copy_skips_lessons_without_a_covering_assignment_or_free_slot(): void
    {
        $w = $this->world();
        $term1 = DB::table('academic_terms')->find($w['term']);
        $later = $this->createAcademicTerm($w['year'], ['term_order' => 2]);
        // A term-bound assignment of the source term cannot teach in the later term.
        $bound = $this->createTeacherAssignment($w['year'], $w['grade'], $w['otherSection'], $w['subject'], $this->createTeacher(), [
            'academic_term_id' => $w['term'], 'start_date' => $term1->start_date, 'end_date' => $term1->end_date,
        ]);
        $this->createTimetableLesson($w['term'], $w['assignment'], $w['period'], 2);
        $skipped = $this->createTimetableLesson($w['term'], $bound, $w['period'], 3);
        $this->actingAs($this->userWithPermissions('academic.timetables.manage'), 'web');
        $path = "/api/academic/years/{$w['year']}/terms/$later/timetable/copy";

        $this->postJson($path, ['source_term_id' => (string) $w['term'], 'keep_rooms' => false])->assertCreated()
            ->assertJsonPath('data.copied_lessons', 1)
            ->assertJsonPath('data.skipped.0.lesson_id', $skipped)->assertJsonPath('data.skipped.0.reason', 'no_covering_assignment');

        // A slot already taken by the same teacher in the target term is reported, not fatal.
        DB::table('weekly_timetable_entries')->where('academic_term_id', $later)->delete();
        $laterPeriod = (int) DB::table('school_periods')->where('academic_term_id', $later)->value('id');
        $busy = $this->createTeacherAssignment($w['year'], $w['grade'], $w['otherSection'], $w['subject'], $w['teacher'], ['role_in_class' => 'co_teacher']);
        $this->createTimetableLesson($later, $busy, $laterPeriod, 2);
        $this->postJson($path, ['source_term_id' => (string) $w['term'], 'class_section_ids' => [(string) $w['section']]])->assertCreated()
            ->assertJsonPath('data.copied_lessons', 0)->assertJsonPath('data.skipped.0.reason', 'slot_conflict');
    }

    public function test_the_copy_validates_its_terms_and_payload(): void
    {
        $w = $this->world();
        $later = $this->createAcademicTerm($w['year'], ['term_order' => 2]);
        $otherYear = $this->createAcademicYear();
        $foreignTerm = $this->createAcademicTerm($otherYear);
        $this->actingAs($this->userWithPermissions('academic.timetables.manage'), 'web');
        $path = "/api/academic/years/{$w['year']}/terms/$later/timetable/copy";

        $this->postJson($path, ['source_term_id' => (string) $later])->assertConflict()->assertExactJson(['message' => 'Choose a different term to copy the timetable from.']);
        $this->postJson($path, ['source_term_id' => (string) $foreignTerm])->assertNotFound();
        $this->postJson($path, ['source_term_id' => '9999999'])->assertNotFound();
        foreach ([[], ['source_term_id' => 5], ['source_term_id' => '1', 'class_section_ids' => []], ['source_term_id' => '1', 'keep_rooms' => 'yes'], ['source_term_id' => '1', 'extra' => true]] as $body) {
            $this->postJson($path, $body)->assertUnprocessable();
        }

        // A period number with different times blocks the copy.
        $this->createSchoolPeriod($w['year'], $later, 1, '07:00', '07:45');
        $this->postJson($path, ['source_term_id' => (string) $w['term']])->assertConflict()
            ->assertExactJson(['message' => 'Period 1 has different times in the target term.']);

        DB::table('academic_terms')->where('id', $later)->update(['is_locked' => true]);
        $this->postJson($path, ['source_term_id' => (string) $w['term']])->assertConflict()->assertExactJson(['message' => 'The target academic term is locked.']);

        $this->actingAs($this->userWithPermissions('academic.timetables.view'), 'web');
        $this->postJson($path, ['source_term_id' => (string) $w['term']])->assertForbidden();
    }

    /** @return array<string, int> */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $section = $this->createClassSection($year, $grade);
        $teacher = $this->createTeacher();

        return [
            'year' => $year, 'term' => $term, 'grade' => $grade, 'subject' => $subject, 'section' => $section,
            'otherSection' => $this->createClassSection($year, $grade), 'teacher' => $teacher,
            'period' => $this->createSchoolPeriod($year, $term),
            'assignment' => $this->createTeacherAssignment($year, $grade, $section, $subject, $teacher),
        ];
    }

    private function lessons(array $w, int $section): string
    {
        return "/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/$section/timetable";
    }
}
