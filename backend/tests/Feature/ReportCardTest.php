<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class ReportCardTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_a_term_report_card_is_an_arabic_pdf_built_from_the_published_snapshot(): void
    {
        $w = $this->published();
        $this->actingAs($this->userWithPermissions('academic.report_cards.view'), 'web');

        $response = $this->get("/api/academic/years/{$w['year']}/terms/{$w['term']}/students/{$w['student']}/report-card")->assertOk();
        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename="report-card-term-', $response->headers->get('Content-Disposition'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertGreaterThan(8000, strlen($pdf));
        // The Arabic font is embedded, so the shaped glyphs travel with the document.
        $this->assertStringContainsString('XBRiyaz', $pdf);
    }

    public function test_markup_in_names_is_escaped_and_does_not_break_the_document(): void
    {
        $w = $this->published(['name_ar' => '<script>alert(1)</script> & طالب']);
        $this->actingAs($this->userWithPermissions('academic.report_cards.view'), 'web');

        $this->get("/api/academic/years/{$w['year']}/terms/{$w['term']}/students/{$w['student']}/report-card")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_the_final_card_and_the_transcript_need_their_publications(): void
    {
        $w = $this->published();
        $this->actingAs($this->userWithPermissions('academic.report_cards.view'), 'web');

        $this->get("/api/academic/years/{$w['year']}/students/{$w['student']}/report-card")->assertNotFound();
        $transcript = $this->get("/api/academic/students/{$w['student']}/transcript")->assertOk();
        $this->assertStringStartsWith('%PDF-', $transcript->getContent());

        $final = DB::table('result_publications')->insertGetId([
            'academic_year_id' => $w['year'], 'class_section_id' => $w['section'], 'kind' => 'final', 'version' => 1, 'grading_scale_id' => $w['scale'],
            'scale_snapshot' => DB::table('result_publications')->where('id', $w['publication'])->value('scale_snapshot'), 'pass_percentage' => '50', 'students_count' => 1,
            'published_by_user_id' => $w['actor'],
        ]);
        DB::table('result_student_totals')->insert(['result_publication_id' => $final, 'student_id' => $w['student'], 'student_enrollment_id' => $w['enrollment'], 'average_percentage' => '88.5', 'letter' => 'B', 'passed' => true, 'rank' => 1, 'subjects_count' => 1]);
        $this->get("/api/academic/years/{$w['year']}/students/{$w['student']}/report-card")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_revoked_or_missing_publication_produces_no_document(): void
    {
        $w = $this->published();
        $this->actingAs($this->userWithPermissions('academic.report_cards.view'), 'web');
        $other = $this->createStudent();
        $path = "/api/academic/years/{$w['year']}/terms/{$w['term']}/students";

        $this->get("$path/$other/report-card")->assertNotFound();
        $this->get("$path/9999999/report-card")->assertNotFound();
        $this->get("/api/academic/years/{$w['year']}/terms/9999999/students/{$w['student']}/report-card")->assertNotFound();
        $this->get('/api/academic/students/9999999/transcript')->assertNotFound();
        $this->get("/api/academic/students/$other/transcript")->assertNotFound();
        $this->get("$path/{$w['student']}/report-card?x=1")->assertUnprocessable();

        DB::table('result_publications')->where('id', $w['publication'])->update(['status' => 'revoked', 'revoked_at' => now(), 'revoke_reason' => 'wrong marks']);
        $this->get("$path/{$w['student']}/report-card")->assertNotFound();
        $this->get("/api/academic/students/{$w['student']}/transcript")->assertNotFound();
    }

    public function test_documents_need_the_report_card_permission(): void
    {
        $w = $this->published();
        $this->actingAs($this->userWithPermissions('academic.results.view', 'academic.students.view'), 'web');

        $this->get("/api/academic/years/{$w['year']}/terms/{$w['term']}/students/{$w['student']}/report-card")->assertForbidden();
        $this->get("/api/academic/students/{$w['student']}/transcript")->assertForbidden();
        $this->get("/api/academic/years/{$w['year']}/students/{$w['student']}/report-card")->assertForbidden();
    }

    /** @return array<string, int> */
    private function published(array $student = []): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $studentId = $this->createStudent(null, $student);
        $enrollment = $this->createEnrollment($studentId, $year, $grade, $section);
        $subject = $this->createSubject(['name_ar' => 'الرياضيات']);
        $actor = $this->createUser();
        $scale = DB::table('grading_scales')->insertGetId(['code' => 'S', 'name_ar' => 'سلم', 'is_default' => true]);
        $bands = [['label' => 'F', 'min' => '0.00', 'max' => '49.99'], ['label' => 'B', 'min' => '50.00', 'max' => '100.00']];
        foreach ($bands as $band) {
            DB::table('grading_scale_bands')->insert(['grading_scale_id' => $scale, 'label' => $band['label'], 'min_percentage' => $band['min'], 'max_percentage' => $band['max']]);
        }
        $publication = DB::table('result_publications')->insertGetId([
            'academic_year_id' => $year, 'academic_term_id' => $term, 'class_section_id' => $section, 'kind' => 'term', 'version' => 1, 'grading_scale_id' => $scale,
            'scale_snapshot' => json_encode(['id' => $scale, 'pass_percentage' => '50.00', 'bands' => $bands]), 'pass_percentage' => '50', 'students_count' => 1, 'published_by_user_id' => $actor,
        ]);
        DB::table('result_student_totals')->insert(['result_publication_id' => $publication, 'student_id' => $studentId, 'student_enrollment_id' => $enrollment, 'average_percentage' => '82.5', 'letter' => 'B', 'passed' => true, 'rank' => 1, 'subjects_count' => 1]);
        DB::table('result_subject_scores')->insert(['result_publication_id' => $publication, 'student_id' => $studentId, 'subject_id' => $subject, 'percentage' => '82.5', 'letter' => 'B', 'passed' => true, 'breakdown' => '{}']);

        return ['year' => $year, 'term' => $term, 'section' => $section, 'student' => $studentId, 'enrollment' => $enrollment, 'scale' => $scale, 'publication' => $publication, 'actor' => $actor];
    }
}
