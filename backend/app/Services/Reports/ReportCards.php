<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Builds Arabic right-to-left report cards and transcripts from the published result snapshots only.
 * Live marks never appear on these documents, and a revoked publication produces nothing.
 */
class ReportCards
{
    /**
     * A term report card, or the final year card when no term is given. Null when no published result includes the student.
     */
    public function card(int $yearId, ?int $termId, int $studentId): ?string
    {
        $row = $this->publishedTotal($yearId, $termId, $studentId);
        if ($row === null) {
            return null;
        }
        $subjects = DB::table('public.result_subject_scores as score')->join('public.subjects as subject', 'subject.id', '=', 'score.subject_id')
            ->where('score.result_publication_id', $row->publication_id)->where('score.student_id', $studentId)->orderBy('subject.name_ar')
            ->get(['subject.name_ar', 'subject.name_en', 'score.percentage', 'score.letter', 'score.passed']);

        return $this->render('reports.report-card', [
            'school' => $this->school(), 'student' => $this->student($studentId), 'row' => $row, 'subjects' => $subjects,
            'scale' => json_decode($row->scale_snapshot, true), 'generatedAt' => CarbonImmutable::now()->format('Y-m-d'),
        ]);
    }

    /**
     * Every published result of the student, by academic year. Null when the student has none.
     */
    public function transcript(int $studentId): ?string
    {
        $totals = DB::table('public.result_student_totals as total')->join('public.result_publications as publication', 'publication.id', '=', 'total.result_publication_id')
            ->join('public.academic_years as year', 'year.id', '=', 'publication.academic_year_id')
            ->join('public.class_sections as section', 'section.id', '=', 'publication.class_section_id')
            ->join('public.grade_levels as grade', 'grade.id', '=', 'section.grade_level_id')
            ->leftJoin('public.academic_terms as term', 'term.id', '=', 'publication.academic_term_id')
            ->where('total.student_id', $studentId)->where('publication.status', 'published')
            ->orderBy('year.start_date')->orderByRaw("publication.kind = 'final'")->orderBy('term.term_order')
            ->get([
                'total.id as total_id', 'publication.id as publication_id', 'publication.kind', 'publication.academic_year_id', 'year.name as year_name',
                'grade.name_ar as grade_name', 'section.name_ar as section_name', 'term.name_ar as term_name',
                'total.average_percentage', 'total.letter', 'total.passed', 'total.rank', 'publication.students_count',
            ]);
        if ($totals->isEmpty()) {
            return null;
        }
        $subjects = DB::table('public.result_subject_scores as score')->join('public.subjects as subject', 'subject.id', '=', 'score.subject_id')
            ->whereIn('score.result_publication_id', $totals->pluck('publication_id'))->where('score.student_id', $studentId)->orderBy('subject.name_ar')
            ->get(['score.result_publication_id', 'subject.name_ar', 'score.percentage', 'score.letter', 'score.passed'])->groupBy('result_publication_id');

        return $this->render('reports.transcript', [
            'school' => $this->school(), 'student' => $this->student($studentId), 'years' => $totals->groupBy('academic_year_id'),
            'subjects' => $subjects, 'generatedAt' => CarbonImmutable::now()->format('Y-m-d'),
        ]);
    }

    private function publishedTotal(int $yearId, ?int $termId, int $studentId): ?object
    {
        return DB::table('public.result_student_totals as total')->join('public.result_publications as publication', 'publication.id', '=', 'total.result_publication_id')
            ->join('public.academic_years as year', 'year.id', '=', 'publication.academic_year_id')
            ->join('public.class_sections as section', 'section.id', '=', 'publication.class_section_id')
            ->join('public.grade_levels as grade', 'grade.id', '=', 'section.grade_level_id')
            ->leftJoin('public.academic_terms as term', 'term.id', '=', 'publication.academic_term_id')
            ->where('total.student_id', $studentId)->where('publication.status', 'published')->where('publication.academic_year_id', $yearId)
            ->when($termId === null, fn ($query) => $query->where('publication.kind', 'final'), fn ($query) => $query->where('publication.academic_term_id', $termId))
            ->first([
                'publication.id as publication_id', 'publication.kind', 'publication.scale_snapshot', 'publication.pass_percentage', 'publication.students_count', 'publication.published_at',
                'year.name as year_name', 'grade.name_ar as grade_name', 'section.name_ar as section_name', 'term.name_ar as term_name',
                'total.average_percentage', 'total.letter', 'total.passed', 'total.rank',
            ]);
    }

    private function student(int $studentId): object
    {
        return DB::table('public.students')->where('id', $studentId)->first(['id', 'student_number', 'name_ar', 'name_en', 'birth_date']);
    }

    private function school(): object
    {
        return DB::table('public.school_profile')->first(['name']) ?? (object) ['name' => ''];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $view, array $data): string
    {
        $directory = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($directory);
        $pdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $directory, 'default_font' => 'xbriyaz', 'directionality' => 'rtl',
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'margin_top' => 14, 'margin_bottom' => 14, 'margin_left' => 12, 'margin_right' => 12,
        ]);
        $pdf->SetTitle('Report');
        $pdf->WriteHTML(View::make($view, $data)->render());

        return $pdf->Output('', Destination::STRING_RETURN);
    }
}
