<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class KeysetPaginationTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const TOTAL = 53;

    public function test_academic_years_page_newest_first_without_gaps_or_repeats(): void
    {
        $ids = [];
        foreach (range(1, self::TOTAL) as $i) {
            $ids[] = $this->createAcademicYear(['start_date' => (2100 + $i).'-09-01', 'end_date' => (2101 + $i).'-06-30']);
        }
        $this->actingAs($this->userWithPermissions('academic.years.view'), 'web');

        $seen = $this->walk('/api/academic/years');

        $this->assertSame(array_map('strval', array_reverse($ids)), $seen);
    }

    public function test_stages_and_sections_page_by_their_natural_order(): void
    {
        $this->actingAs($this->userWithPermissions('academic.stages.view', 'academic.sections.view'), 'web');
        $stages = [];
        foreach (range(1, self::TOTAL) as $i) {
            // Several stages share a display order, so the identifier breaks the tie.
            $stages[] = $this->createEducationalStage(['display_order' => 1 + intdiv($i, 5)]);
        }
        $this->assertSame(array_map('strval', $stages), $this->walk('/api/academic/stages'));

        $year = $this->createAcademicYear();
        $gradeA = $this->createGradeLevel($stages[0]);
        $gradeB = $this->createGradeLevel($stages[1]);
        $expected = [];
        foreach (range(1, self::TOTAL) as $i) {
            $grade = $i % 2 === 0 ? $gradeA : $gradeB;
            $expected[] = [$grade === $gradeA ? 0 : 1, sprintf('S%03d', 1000 - $i), $this->createClassSection($year, $grade, ['section_code' => sprintf('S%03d', 1000 - $i)])];
        }
        usort($expected, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        // Grades were created A then B, so sorting by grade id puts A first.
        $this->assertSame(array_map(fn (array $row): string => (string) $row[2], $expected), $this->walk("/api/academic/years/$year/sections"));
        $this->assertSame(
            array_values(array_map(fn (array $row): string => (string) $row[2], array_filter($expected, fn (array $row): bool => $row[0] === 0))),
            $this->walk("/api/academic/years/$year/sections", '&grade_level_id='.$gradeA),
        );
    }

    public function test_curriculum_assignments_and_assessments_page(): void
    {
        $this->actingAs($this->userWithPermissions('academic.curriculum.view', 'academic.assessments.view'), 'web');
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $curriculum = [];
        foreach (range(1, self::TOTAL) as $ignored) {
            $curriculum[] = $this->createCurriculumSubject($year, $grade, $this->createSubject());
        }
        $this->assertSame(array_map('strval', $curriculum), $this->walk("/api/academic/years/$year/grades/$grade/curriculum-subjects"));

        $this->createCurriculumSubject($year, $grade, $subject);
        $termRow = DB::table('academic_terms')->find($term);
        $assessments = [];
        foreach (range(1, self::TOTAL) as $i) {
            // Dates descend while identifiers ascend, so the cursor must follow the date order.
            $date = date('Y-m-d', strtotime($termRow->start_date.' +'.(60 - $i).' days'));
            $assessments[$i] = [$date, DB::table('assessments')->insertGetId([
                'academic_year_id' => $year, 'academic_term_id' => $term, 'class_section_id' => $section, 'grade_level_id' => $grade,
                'subject_id' => $subject, 'term_start_date' => $termRow->start_date, 'term_end_date' => $termRow->end_date,
                'title' => "A$i", 'scheduled_date' => $date, 'maximum_score' => 20,
            ])];
        }
        usort($assessments, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $this->assertSame(array_map(fn (array $row): string => (string) $row[1], $assessments), $this->walk("/api/academic/years/$year/terms/$term/sections/$section/assessments"));
    }

    public function test_marks_page_by_student_while_the_cursor_is_the_mark_identifier(): void
    {
        $this->actingAs($this->userWithPermissions('academic.marks.view'), 'web');
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $termRow = DB::table('academic_terms')->find($term);
        $assessment = DB::table('assessments')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'class_section_id' => $section, 'grade_level_id' => $grade,
            'subject_id' => $subject, 'term_start_date' => $termRow->start_date, 'term_end_date' => $termRow->end_date,
            'title' => 'Quiz', 'scheduled_date' => $termRow->start_date, 'maximum_score' => 20,
        ]);
        $actor = $this->createUser();
        $students = [];
        foreach (range(1, self::TOTAL) as $ignored) {
            $students[] = $this->createStudent();
        }
        // Marks are inserted in reverse student order, so mark identifiers and student order disagree.
        $marks = [];
        foreach (array_reverse($students) as $student) {
            $enrollment = $this->createEnrollment($student, $year, $grade, $section);
            $marks[$student] = DB::table('student_marks')->insertGetId([
                'assessment_id' => $assessment, 'student_enrollment_id' => $enrollment, 'student_id' => $student, 'academic_year_id' => $year,
                'academic_term_id' => $term, 'class_section_id' => $section, 'grade_level_id' => $grade, 'subject_id' => $subject,
                'scheduled_date' => $termRow->start_date, 'maximum_score' => 20, 'status' => 'graded', 'score' => 10, 'recorded_by_user_id' => $actor,
            ]);
        }
        ksort($marks);

        $this->assertSame(array_map('strval', array_values($marks)), $this->walk("/api/academic/years/$year/terms/$term/sections/$section/assessments/$assessment/marks"));
    }

    public function test_cursors_and_other_parameters_are_validated(): void
    {
        $this->actingAs($this->userWithPermissions('academic.years.view', 'academic.stages.view'), 'web');
        $this->createAcademicYear();

        foreach (['after_id=0', 'after_id=abc', 'after_id=', 'after_id=1&after_id=2', 'limit=5', 'after_id=9223372036854775808'] as $query) {
            $this->getJson('/api/academic/years?'.$query)->assertUnprocessable()->assertJsonValidationErrors('after_id');
        }
        // A cursor that matches no row yields an empty page, never an error.
        $this->getJson('/api/academic/years?after_id=9223372036854775807')->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
        $this->getJson('/api/academic/stages?after_id=1')->assertOk();
    }

    /**
     * Follow next_after_id until it runs out and return every identifier in order.
     *
     * @return list<string>
     */
    private function walk(string $path, string $extra = ''): array
    {
        $seen = [];
        $cursor = null;
        for ($page = 0; $page < 5; $page++) {
            $query = ltrim(($cursor === null ? '' : "after_id=$cursor").$extra, '&');
            $response = $this->getJson($path.($query === '' ? '' : '?'.$query))->assertOk();
            $ids = array_map(fn ($row) => (string) $row['id'], $response->json('data'));
            $this->assertLessThanOrEqual(50, count($ids));
            array_push($seen, ...$ids);
            $cursor = $response->json('meta.next_after_id');
            if ($cursor === null) {
                return $seen;
            }
            $this->assertCount(50, $ids, 'A page with a next cursor is full');
        }
        $this->fail('The listing did not end.');
    }
}
