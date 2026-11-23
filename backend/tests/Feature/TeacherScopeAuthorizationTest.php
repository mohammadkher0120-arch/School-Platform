<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\TeachingScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PostgresSchemaInvariantTestCase;

/**
 * Teachers act through "_own" permissions, which only apply to sections, subjects and lessons
 * covered by their active assignments (IDOR boundary).
 */
class TeacherScopeAuthorizationTest extends PostgresSchemaInvariantTestCase
{
    private const OWN = [
        'academic.timetables.view_own', 'academic.attendance.view_own', 'academic.attendance.manage_own',
        'academic.assessments.view_own', 'academic.assessments.manage_own',
        'academic.marks.view_own', 'academic.marks.manage_own',
    ];

    public function test_a_teacher_reads_only_the_timetable_and_attendance_of_assigned_sections(): void
    {
        $world = $this->world();
        $this->actingAs($world['teacherUser'], 'web');

        $this->getJson($this->timetable($world, $world['section']))->assertOk();
        $this->getJson($this->timetable($world, $world['otherSection']))->assertForbidden();
        $this->getJson("/api/academic/years/{$world['year']}/terms/{$world['term']}/periods")->assertOk();
        $this->getJson($this->attendance($world, $world['section']))->assertOk();
        $this->getJson($this->attendance($world, $world['otherSection']))->assertForbidden();
        $this->getJson($this->timetable($world, PHP_INT_MAX))->assertForbidden();
    }

    public function test_a_teacher_records_attendance_only_for_own_lessons(): void
    {
        $world = $this->world();
        $this->actingAs($world['teacherUser'], 'web');
        $path = $this->attendance($world, $world['section']);
        $records = ['records' => [['student_id' => $world['student'], 'status' => 'present']]];

        $this->postJson("$path/lessons/{$world['colleagueLesson']}", $records)->assertForbidden();
        $this->postJson("$path/lessons/{$world['ownLesson']}", $records)->assertCreated();
        $record = (int) DB::table('student_attendance_records')->value('id');
        $this->patchJson("$path/records/$record", ['status' => 'late'])->assertOk();

        // A colleague's session cannot be corrected by this teacher.
        $this->actingAs($world['colleagueUser'], 'web');
        $this->patchJson("$path/records/$record", ['status' => 'absent'])->assertForbidden();
        $this->actingAs($world['teacherUser'], 'web');
        $this->postJson($this->attendance($world, $world['otherSection']).'/lessons/'.$world['ownLesson'], $records)->assertForbidden();
    }

    public function test_a_teacher_manages_assessments_and_marks_only_for_assigned_subjects(): void
    {
        $world = $this->world();
        $this->actingAs($world['teacherUser'], 'web');
        $base = "/api/academic/years/{$world['year']}/terms/{$world['term']}/sections/{$world['section']}/assessments";
        $payload = ['subject_id' => $world['subject'], 'title' => 'Quiz', 'scheduled_date' => '2026-10-15', 'maximum_score' => 20];

        $this->postJson($base, $payload)->assertCreated();
        $this->postJson($base, [...$payload, 'subject_id' => $world['otherSubject']])->assertForbidden();
        $this->postJson($base, ['title' => 'No subject'])->assertForbidden();
        $this->getJson($base)->assertOk();
        $this->patchJson("$base/{$world['ownAssessment']}", ['title' => 'Renamed'])->assertOk();
        $this->patchJson("$base/{$world['colleagueAssessment']}", ['title' => 'Renamed'])->assertForbidden();

        $marks = "$base/{$world['ownAssessment']}/marks";
        $this->postJson($marks, ['records' => [['student_id' => $world['student'], 'status' => 'graded', 'score' => '10']]])->assertCreated();
        $this->getJson($marks)->assertOk();
        $this->getJson("$base/{$world['colleagueAssessment']}/marks")->assertForbidden();
        $this->postJson("$base/{$world['colleagueAssessment']}/marks", ['records' => [['student_id' => $world['student'], 'status' => 'absent', 'score' => null]]])
            ->assertForbidden();
        $this->getJson("$base/9999999/marks")->assertForbidden();
    }

    public function test_assessments_and_marks_of_another_section_are_not_reachable(): void
    {
        $world = $this->world();
        $this->actingAs($world['teacherUser'], 'web');
        $other = "/api/academic/years/{$world['year']}/terms/{$world['term']}/sections/{$world['otherSection']}/assessments";

        $this->getJson($other)->assertForbidden();
        $this->postJson($other, ['subject_id' => $world['subject'], 'title' => 'Quiz', 'scheduled_date' => '2026-10-15', 'maximum_score' => 20])->assertForbidden();
        $this->getJson("$other/{$world['ownAssessment']}/marks")->assertForbidden();
    }

    public function test_inactive_assignments_and_inactive_teachers_lose_access(): void
    {
        $world = $this->world();
        $this->actingAs($world['teacherUser'], 'web');
        $this->getJson($this->attendance($world, $world['section']))->assertOk();

        // An assignment that still covers scheduled lessons cannot be deactivated, so the lessons go first.
        $this->assertThrowsSqlState(fn () => DB::table('teacher_class_assignments')->where('id', $world['assignment'])->update(['is_active' => false]), '23514');
        DB::table('weekly_timetable_entries')->where('id', $world['ownLesson'])->delete();
        DB::table('teacher_class_assignments')->where('id', $world['assignment'])->update(['is_active' => false]);
        $this->getJson($this->attendance($world, $world['section']))->assertForbidden();
        DB::table('teacher_class_assignments')->where('id', $world['assignment'])->update(['is_active' => true]);
        $this->getJson($this->attendance($world, $world['section']))->assertOk();

        DB::table('teachers')->where('id', $world['teacher'])->update(['is_active' => false]);
        $this->app->forgetInstance(TeachingScope::class);
        $this->getJson($this->attendance($world, $world['section']))->assertForbidden();
    }

    public function test_school_wide_permissions_bypass_the_scope_and_plain_accounts_are_denied(): void
    {
        $world = $this->world();
        $this->actingAs($this->userWithPermissions('academic.attendance.view', 'academic.assessments.view', 'academic.marks.view', 'academic.timetables.view'), 'web');
        $this->getJson($this->attendance($world, $world['otherSection']))->assertOk();
        $this->getJson($this->timetable($world, $world['otherSection']))->assertOk();
        $this->getJson($this->attendance($world, PHP_INT_MAX))->assertNotFound();
        $this->getJson("/api/academic/years/{$world['year']}/terms/{$world['term']}/sections/{$world['section']}/assessments/9999999/marks")->assertNotFound();

        // An account that is not linked to a teacher profile gets nothing from the scoped permissions.
        $this->actingAs($this->userWithPermissions(...self::OWN), 'web');
        $this->getJson($this->attendance($world, $world['section']))->assertForbidden();
        $this->actingAs(User::factory()->create(), 'web');
        $this->getJson($this->attendance($world, $world['section']))->assertForbidden();
    }

    private function world(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $otherSection = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $otherSubject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $this->createCurriculumSubject($year, $grade, $otherSubject);
        $period = DB::table('school_periods')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'period_number' => 1, 'start_time' => '08:00', 'end_time' => '09:00',
        ]);
        $second = DB::table('school_periods')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'period_number' => 2, 'start_time' => '09:00', 'end_time' => '10:00',
        ]);

        $teacherUser = $this->userWithPermissions(...self::OWN);
        $colleagueUser = $this->userWithPermissions(...self::OWN);
        $teacher = $this->createTeacher($teacherUser->id);
        $colleague = $this->createTeacher($colleagueUser->id);
        $assignment = $this->assign($year, $grade, $section, $subject, $teacher);
        $colleagueAssignment = $this->assign($year, $grade, $section, $otherSubject, $colleague);
        $ownLesson = $this->lesson($year, $term, $section, $assignment, $teacher, $subject, $period, 2, '08:00', '09:00');
        $colleagueLesson = $this->lesson($year, $term, $section, $colleagueAssignment, $colleague, $otherSubject, $second, 2, '09:00', '10:00');

        $student = $this->createStudent();
        $this->createEnrollment($student, $year, $grade, $section);

        return compact(
            'year', 'term', 'grade', 'section', 'otherSection', 'subject', 'otherSubject', 'teacherUser', 'colleagueUser',
            'teacher', 'assignment', 'ownLesson', 'colleagueLesson', 'student',
        ) + [
            'ownAssessment' => $this->assessment($year, $term, $section, $grade, $subject),
            'colleagueAssessment' => $this->assessment($year, $term, $section, $grade, $otherSubject),
        ];
    }

    private function assign(int $year, int $grade, int $section, int $subject, int $teacher): int
    {
        return DB::table('teacher_class_assignments')->insertGetId([
            'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $section,
            'subject_id' => $subject, 'teacher_id' => $teacher, 'start_date' => '2026-09-01',
        ]);
    }

    private function lesson(int $year, int $term, int $section, int $assignment, int $teacher, int $subject, int $period, int $weekday, string $start, string $end): int
    {
        $row = DB::table('academic_terms')->find($term);

        return DB::table('weekly_timetable_entries')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'class_section_id' => $section,
            'teacher_class_assignment_id' => $assignment, 'teacher_id' => $teacher, 'subject_id' => $subject,
            'school_period_id' => $period, 'weekday' => $weekday, 'start_time' => $start, 'end_time' => $end,
            'term_start_date' => $row->start_date, 'term_end_date' => $row->end_date,
        ]);
    }

    private function assessment(int $year, int $term, int $section, int $grade, int $subject): int
    {
        return DB::table('assessments')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'class_section_id' => $section,
            'grade_level_id' => $grade, 'subject_id' => $subject, 'term_start_date' => '2026-09-01',
            'term_end_date' => '2027-01-15', 'title' => 'Fixture', 'scheduled_date' => '2026-10-15', 'maximum_score' => '20',
        ]);
    }

    private function timetable(array $world, int $section): string
    {
        return "/api/academic/years/{$world['year']}/terms/{$world['term']}/sections/$section/timetable";
    }

    private function attendance(array $world, int $section): string
    {
        return "/api/academic/years/{$world['year']}/terms/{$world['term']}/sections/$section/attendance/2026-09-08";
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'scope-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->where('name', $name)->first()
                ?? Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
