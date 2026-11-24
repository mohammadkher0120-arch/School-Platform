<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DeliversSpreadsheets;
use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Services\AttendanceSummary;
use App\Services\Reports\Spreadsheet;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Enrollment, roster, attendance and published-result exports. Each answers with a CSV or XLSX download.
 */
class AcademicReportController extends Controller
{
    use DeliversSpreadsheets, RespondsWithJson;

    private const MAX_DAYS = 366;

    private const STATUSES = ['active', 'transferred', 'withdrawn', 'promoted', 'retained', 'graduated', 'suspended'];

    public function __construct(
        private readonly AttendanceSummary $summary,
    ) {}

    public function enrollments(Request $request): StreamedResponse
    {
        $filters = $this->listQuery($request, [
            'academic_year_id' => 'id', 'grade_level_id' => 'id', 'class_section_id' => 'id', 'status' => self::STATUSES, 'format' => Spreadsheet::FORMATS,
        ]);
        $year = $filters['academic_year_id'] ?? DB::table('public.academic_years')->where('is_current', true)->value('id');
        if ($year === null) {
            throw ValidationException::withMessages(['academic_year_id' => 'Name an academic year or set a current one.']);
        }
        $query = DB::table('public.student_enrollments as enrollment')
            ->join('public.students as student', 'student.id', '=', 'enrollment.student_id')
            ->join('public.academic_years as year', 'year.id', '=', 'enrollment.academic_year_id')
            ->join('public.grade_levels as grade', 'grade.id', '=', 'enrollment.grade_level_id')
            ->join('public.class_sections as section', 'section.id', '=', 'enrollment.class_section_id')
            ->where('enrollment.academic_year_id', (int) $year)
            ->orderBy('grade.level_order')->orderBy('section.section_code')->orderBy('student.name_ar')->orderBy('enrollment.id')
            ->select('year.name as year_name', 'grade.name_ar as grade_name', 'section.name_ar as section_name', 'student.student_number', 'student.name_ar', 'student.name_en',
                'student.gender', 'enrollment.status', 'enrollment.enrollment_type', 'enrollment.enrollment_date', 'enrollment.end_date');
        foreach (['grade_level_id' => 'enrollment.grade_level_id', 'class_section_id' => 'enrollment.class_section_id'] as $filter => $column) {
            if ($filters[$filter] !== null) {
                $query->where($column, (int) $filters[$filter]);
            }
        }
        if ($filters['status'] !== null) {
            $query->where('enrollment.status', $filters['status']);
        }

        return $this->deliver('enrollments', $filters, ['Academic year', 'Grade', 'Section', 'Student number', 'Name (ar)', 'Name (en)', 'Gender', 'Status', 'Enrollment type', 'Enrolled on', 'Ended on'],
            Spreadsheet::rowsOf($query, fn (object $r): array => [$r->year_name, $r->grade_name, $r->section_name, $r->student_number, $r->name_ar, $r->name_en, $r->gender, $r->status, $r->enrollment_type, $r->enrollment_date, $r->end_date]));
    }

    /** The active students of one section with the primary guardian's contact. */
    public function roster(Request $request, string $section): StreamedResponse
    {
        $filters = $this->listQuery($request, ['format' => Spreadsheet::FORMATS]);
        $id = $this->identifier($section);
        abort_unless(DB::table('public.class_sections')->where('id', $id)->exists(), 404);
        $primary = fn (string $column): string => "(select guardian.{$column} from public.guardian_student as link join public.guardians as guardian on guardian.id = link.guardian_id
            where link.student_id = student.id and link.is_active and link.is_primary_contact and guardian.deleted_at is null order by link.id limit 1)";
        $query = DB::table('public.student_enrollments as enrollment')->join('public.students as student', 'student.id', '=', 'enrollment.student_id')
            ->where('enrollment.class_section_id', $id)->where('enrollment.status', 'active')->whereNull('student.deleted_at')
            ->orderBy('student.name_ar')->orderBy('student.id')
            ->selectRaw('student.student_number, student.name_ar, student.name_en, student.gender, student.birth_date, '.$primary('name_ar').' as guardian_name, '.$primary('primary_phone').' as guardian_phone');

        return $this->deliver("roster-section-{$id}", $filters + ['class_section_id' => $id], ['Student number', 'Name (ar)', 'Name (en)', 'Gender', 'Birth date', 'Guardian', 'Guardian phone'],
            Spreadsheet::rowsOf($query, fn (object $r): array => [$r->student_number, $r->name_ar, $r->name_en, $r->gender, $r->birth_date, $r->guardian_name, $r->guardian_phone]));
    }

    /** Attendance totals per student between two dates. */
    public function attendance(Request $request): StreamedResponse
    {
        $filters = $this->listQuery($request, [
            'from' => 'date', 'to' => 'date', 'source' => AttendanceSummary::SOURCES, 'class_section_id' => 'id', 'format' => Spreadsheet::FORMATS,
        ]);
        foreach (['from', 'to'] as $required) {
            if ($filters[$required] === null) {
                throw ValidationException::withMessages([$required => 'Supply from and to dates.']);
            }
        }
        $from = CarbonImmutable::parse($filters['from']);
        $to = CarbonImmutable::parse($filters['to']);
        if ($to->lessThan($from) || $from->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'The range must end on or after its start and span at most '.self::MAX_DAYS.' days.']);
        }
        $rows = $this->summary->rows($filters['source'] ?? 'daily', $filters['from'], $filters['to']);
        if ($filters['class_section_id'] !== null) {
            $rows->where('record.class_section_id', (int) $filters['class_section_id']);
        }
        $query = DB::query()->fromSub($this->summary->aggregate($rows, 'student_id', 'student_id'), 'summary')
            ->join('public.students as student', 'student.id', '=', 'summary.student_id')
            ->orderBy('student.name_ar')->orderBy('student.id')->select('student.student_number', 'student.name_ar', 'summary.*');

        return $this->deliver('attendance', $filters, ['Student number', 'Name (ar)', 'Present', 'Absent', 'Late', 'Excused', 'Total', 'Attendance rate %'],
            Spreadsheet::rowsOf($query, function (object $r): array {
                $counts = $this->summary->counts($r);

                return [$r->student_number, $r->name_ar, $counts['present'], $counts['absent'], $counts['late'], $counts['excused'], $counts['total'], $counts['attendance_rate']];
            }));
    }

    /** One published result: rank, average, letter, pass or fail, and a column per subject. */
    public function results(Request $request): StreamedResponse
    {
        $filters = $this->listQuery($request, ['result_publication_id' => 'id', 'format' => Spreadsheet::FORMATS]);
        if ($filters['result_publication_id'] === null) {
            throw ValidationException::withMessages(['result_publication_id' => 'Name the result publication.']);
        }
        $publication = (int) $filters['result_publication_id'];
        abort_unless(DB::table('public.result_publications')->where('id', $publication)->where('status', 'published')->exists(), 404);

        $subjects = DB::table('public.result_subject_scores as score')->join('public.subjects as subject', 'subject.id', '=', 'score.subject_id')
            ->where('score.result_publication_id', $publication)->distinct()->orderBy('subject.name_ar')->orderBy('subject.id')->get(['subject.id', 'subject.name_ar']);
        $scores = DB::table('public.result_subject_scores')->where('result_publication_id', $publication)->get(['student_id', 'subject_id', 'percentage'])
            ->groupBy('student_id')->map(fn ($rows) => $rows->pluck('percentage', 'subject_id'));
        $query = DB::table('public.result_student_totals as total')->join('public.students as student', 'student.id', '=', 'total.student_id')
            ->where('total.result_publication_id', $publication)->orderByRaw('total.rank asc nulls last')->orderBy('student.name_ar')->orderBy('student.id')
            ->select('total.student_id', 'total.rank', 'student.student_number', 'student.name_ar', 'total.average_percentage', 'total.letter', 'total.passed');

        return $this->deliver("results-{$publication}", $filters, ['Rank', 'Student number', 'Name (ar)', 'Average %', 'Grade', 'Passed', ...$subjects->pluck('name_ar')->all()],
            Spreadsheet::rowsOf($query, fn (object $r): array => [
                $r->rank, $r->student_number, $r->name_ar, $r->average_percentage, $r->letter, $r->passed ? 'yes' : 'no',
                ...$subjects->map(fn (object $subject) => $scores[$r->student_id][$subject->id] ?? null)->all(),
            ]));
    }
}
