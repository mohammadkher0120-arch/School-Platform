<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Services\AttendanceSummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Attendance totals for one section (per student or per month) and for one student (total or per month).
 */
class AttendanceSummaryController extends Controller
{
    use RespondsWithJson;

    private const MAX_DAYS = 366;

    public function __construct(private readonly AttendanceSummary $summary) {}

    public function section(Request $request, string $year, string $section): JsonResponse
    {
        $query = $this->query($request);
        $yearId = $this->identifier($year);
        $sectionId = $this->identifier($section);
        abort_unless(DB::table('public.class_sections')->where('academic_year_id', $yearId)->where('id', $sectionId)->exists(), 404);
        $rows = $this->summary->rows($query['source'], $query['from'], $query['to'])->where('record.class_section_id', $sectionId);

        if ($query['group'] === 'month') {
            $aggregate = $this->summary->aggregate($rows, "to_char(attendance_date, 'YYYY-MM')", 'month')->orderBy('month');

            return $this->respond($aggregate->get()->map(fn (object $row): array => ['month' => $row->month, ...$this->summary->counts($row)])->all(), 200, ['next_after_id' => null]);
        }

        $aggregate = $this->summary->aggregate($rows, 'student_id', 'student_id')->orderBy('student_id')->limit(self::PAGE_SIZE + 1);
        if ($query['after_id'] !== null) {
            $aggregate->havingRaw('student_id > ?', [$query['after_id']]);
        }
        $records = $aggregate->get()->each(fn (object $row) => $row->id = $row->student_id);

        return $this->page($records, fn (object $row): array => ['student_id' => (string) $row->student_id, ...$this->summary->counts($row)]);
    }

    public function student(Request $request, string $student): JsonResponse
    {
        $query = $this->query($request);
        $studentId = $this->identifier($student);
        abort_unless(DB::table('public.students')->where('id', $studentId)->exists(), 404);
        $rows = $this->summary->rows($query['source'], $query['from'], $query['to'])->where('record.student_id', $studentId);

        if ($query['group'] === 'month') {
            $aggregate = $this->summary->aggregate($rows, "to_char(attendance_date, 'YYYY-MM')", 'month')->orderBy('month');

            return $this->respond($aggregate->get()->map(fn (object $row): array => ['month' => $row->month, ...$this->summary->counts($row)])->all(), 200, ['next_after_id' => null]);
        }
        $aggregate = $this->summary->aggregate($rows, 'student_id', 'student_id')->first();
        $totals = $aggregate ?? (object) ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'total' => 0];

        return $this->respond(['student_id' => (string) $studentId, ...$this->summary->counts($totals)]);
    }

    /**
     * @return array{from: string, to: string, source: string, group: string, after_id: int|null}
     */
    private function query(Request $request): array
    {
        $filters = $this->listQuery($request, [
            'from' => 'date', 'to' => 'date', 'source' => AttendanceSummary::SOURCES, 'group' => AttendanceSummary::GROUPS,
        ]);
        foreach (['from', 'to'] as $required) {
            if ($filters[$required] === null) {
                throw ValidationException::withMessages([$required => 'Supply this date.']);
            }
        }
        $from = CarbonImmutable::parse($filters['from']);
        $to = CarbonImmutable::parse($filters['to']);
        if ($to->lt($from) || $from->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'The range must end on or after the start and span at most one year.']);
        }

        return [
            'from' => $filters['from'], 'to' => $filters['to'], 'source' => $filters['source'] ?? 'daily',
            'group' => $filters['group'] ?? 'student', 'after_id' => $filters['after_id'],
        ];
    }
}
