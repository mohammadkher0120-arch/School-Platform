<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class HolidayTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_holidays_are_managed_within_their_academic_year(): void
    {
        $year = $this->createAcademicYear();
        $this->actingAs($this->userWithPermissions('academic.holidays.view', 'academic.holidays.manage'), 'web');
        $path = "/api/academic/years/$year/holidays";

        $first = $this->postJson($path, ['name_ar' => ' عطلة الخريف ', 'start_date' => '2026-10-10', 'end_date' => '2026-10-12', 'holiday_type' => 'break'])
            ->assertCreated()->assertJsonPath('data.name_ar', 'عطلة الخريف')->assertJsonPath('data.holiday_type', 'break')->json('data.id');
        $second = $this->postJson($path, ['name_ar' => 'يوم وطني', 'start_date' => '2026-11-01', 'end_date' => '2026-11-01'])
            ->assertCreated()->assertJsonPath('data.holiday_type', 'holiday')->json('data.id');

        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($path.'?holiday_type=break')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first);
        $this->getJson($path.'?from=2026-10-12&to=2026-10-31')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first);
        $this->getJson($path.'?from=2026-11-01')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second);
        $this->getJson("$path/$first")->assertOk()->assertJsonPath('data.end_date', '2026-10-12');

        $this->patchJson("$path/$second", ['end_date' => '2026-11-02', 'name_en' => 'National day'])->assertOk()->assertJsonPath('data.end_date', '2026-11-02');
        $this->patchJson("$path/$second", ['end_date' => '2026-10-30'])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->deleteJson("$path/$second")->assertOk();
        $this->getJson("$path/$second")->assertNotFound();
        $this->assertDatabaseCount('school_holidays', 1);
    }

    public function test_holidays_cannot_overlap_or_leave_the_year(): void
    {
        $year = $this->createAcademicYear();
        $other = $this->createAcademicYear();
        $this->actingAs($this->userWithPermissions('academic.holidays.manage'), 'web');
        $path = "/api/academic/years/$year/holidays";
        $this->postJson($path, ['name_ar' => 'أ', 'start_date' => '2026-10-10', 'end_date' => '2026-10-12'])->assertCreated();

        $this->postJson($path, ['name_ar' => 'ب', 'start_date' => '2026-10-12', 'end_date' => '2026-10-14'])->assertConflict()
            ->assertExactJson(['message' => 'The holiday overlaps another holiday of this academic year.']);
        $this->postJson($path, ['name_ar' => 'ب', 'start_date' => '2026-10-13', 'end_date' => '2026-10-14'])->assertCreated();
        // The same dates are free in another year only if they lie inside that year.
        $this->postJson("/api/academic/years/$other/holidays", ['name_ar' => 'ج', 'start_date' => '2026-10-10', 'end_date' => '2026-10-12'])
            ->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $this->postJson($path, ['name_ar' => 'د', 'start_date' => '2025-12-01', 'end_date' => '2025-12-02'])->assertUnprocessable();
        $this->postJson($path, ['name_ar' => 'د', 'start_date' => '2026-12-05', 'end_date' => '2026-12-01'])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        foreach ([['holiday_type' => 'party'], ['start_date' => '2026-02-30'], ['name_ar' => ''], ['extra' => 1]] as $bad) {
            $this->postJson($path, [...['name_ar' => 'هـ', 'start_date' => '2026-12-10', 'end_date' => '2026-12-11'], ...$bad])->assertUnprocessable();
        }

        $this->assertThrowsSqlState(fn () => DB::table('school_holidays')->insert([
            'academic_year_id' => $year, 'name_ar' => 'خارج', 'start_date' => '2030-01-01', 'end_date' => '2030-01-02',
        ]), '23514', 'must fall within its academic year');
        $this->assertCheckViolation(fn () => DB::table('school_holidays')->insert([
            'academic_year_id' => $year, 'name_ar' => 'معكوس', 'start_date' => '2026-12-05', 'end_date' => '2026-12-01',
        ]), 'chk_holiday_dates');
    }

    public function test_a_locked_year_refuses_holiday_changes(): void
    {
        $year = $this->createAcademicYear(['is_locked' => true]);
        $holiday = DB::table('school_holidays')->insertGetId(['academic_year_id' => $year, 'name_ar' => 'عطلة', 'start_date' => '2026-10-10', 'end_date' => '2026-10-10']);
        $this->actingAs($this->userWithPermissions('academic.holidays.manage', 'academic.holidays.view'), 'web');
        $path = "/api/academic/years/$year/holidays";

        $this->postJson($path, ['name_ar' => 'جديدة', 'start_date' => '2026-11-10', 'end_date' => '2026-11-10'])->assertConflict();
        $this->patchJson("$path/$holiday", ['name_en' => 'x'])->assertConflict();
        $this->deleteJson("$path/$holiday")->assertConflict()->assertExactJson(['message' => 'The academic year is locked.']);
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_holidays_are_scoped_to_the_year_and_permissions(): void
    {
        $year = $this->createAcademicYear();
        $other = $this->createAcademicYear();
        $holiday = DB::table('school_holidays')->insertGetId(['academic_year_id' => $year, 'name_ar' => 'عطلة', 'start_date' => '2026-10-10', 'end_date' => '2026-10-10']);

        $this->actingAs($this->userWithPermissions('academic.holidays.view'), 'web');
        $this->getJson("/api/academic/years/$other/holidays/$holiday")->assertNotFound();
        $this->getJson('/api/academic/years/9999999/holidays')->assertNotFound();
        $this->postJson("/api/academic/years/$year/holidays", ['name_ar' => 'x', 'start_date' => '2026-11-10', 'end_date' => '2026-11-10'])->assertForbidden();
        $this->deleteJson("/api/academic/years/$year/holidays/$holiday")->assertForbidden();

        $this->actingAs($this->userWithPermissions('academic.years.view'), 'web');
        $this->getJson("/api/academic/years/$year/holidays")->assertForbidden();
        $this->assertDatabaseCount('school_holidays', 1);
    }

    public function test_attendance_and_assessments_are_refused_on_holidays(): void
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $teacher = $this->createTeacher();
        $assignment = $this->createTeacherAssignment($year, $grade, $section, $subject, $teacher);
        $lesson = $this->createTimetableLesson($term, $assignment, $this->createSchoolPeriod($year, $term), 2);
        $student = $this->createStudent();
        $this->createEnrollment($student, $year, $grade, $section);
        // 2026-09-08 is a Tuesday inside the term.
        DB::table('school_holidays')->insert(['academic_year_id' => $year, 'name_ar' => 'عطلة', 'start_date' => '2026-09-08', 'end_date' => '2026-09-08']);
        $this->actingAs($this->userWithPermissions('academic.attendance.manage', 'academic.assessments.manage'), 'web');

        $base = "/api/academic/years/$year/terms/$term/sections/$section";
        $this->postJson("$base/attendance/2026-09-08/lessons/$lesson", ['records' => [['student_id' => $student, 'status' => 'present']]])
            ->assertConflict()->assertExactJson(['message' => 'The date is a school holiday.']);
        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->postJson("$base/attendance/2026-09-15/lessons/$lesson", ['records' => [['student_id' => $student, 'status' => 'present']]])->assertCreated();

        $assessment = ['subject_id' => $subject, 'title' => 'اختبار', 'maximum_score' => 20];
        $this->postJson("$base/assessments", [...$assessment, 'scheduled_date' => '2026-09-08'])->assertUnprocessable()->assertJsonValidationErrors('scheduled_date');
        $id = $this->postJson("$base/assessments", [...$assessment, 'scheduled_date' => '2026-09-09'])->assertCreated()->json('data.id');
        $this->patchJson("$base/assessments/$id", ['scheduled_date' => '2026-09-08'])->assertUnprocessable()->assertJsonValidationErrors('scheduled_date');
        $this->patchJson("$base/assessments/$id", ['title' => 'معدل'])->assertOk();

        // A holiday added after an assessment was scheduled does not block unrelated edits of that assessment.
        DB::table('school_holidays')->insert(['academic_year_id' => $year, 'name_ar' => 'لاحقة', 'start_date' => '2026-09-09', 'end_date' => '2026-09-09']);
        $this->patchJson("$base/assessments/$id", ['title' => 'معدل مرة أخرى'])->assertOk();
    }
}
