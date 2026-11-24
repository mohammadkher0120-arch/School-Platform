<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StudentAttendanceRequest;
use App\Jobs\SendAbsenceAlerts;
use App\Services\HistoricalSectionEnrollment;
use App\Services\SchoolCalendar;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Homeroom attendance: one status per student and school day, alongside the per-lesson attendance.
 * Status changes are recorded in an append-only correction history.
 */
class DailyAttendanceController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request, string $year, string $term, string $section, string $date): JsonResponse
    {
        $filters = $this->listQuery($request);
        $scope = $this->scope($year, $term, $section, $date);
        $this->context($scope, write: false);
        $query = DB::table('public.daily_attendance_records')->where('class_section_id', $scope['class_section_id'])
            ->where('attendance_date', $scope['attendance_date'])->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }

        return $this->page($query->get(), $this->present(...));
    }

    public function store(StudentAttendanceRequest $request, HistoricalSectionEnrollment $history, SchoolCalendar $calendar, string $year, string $term, string $section, string $date): JsonResponse
    {
        $scope = $this->scope($year, $term, $section, $date);
        $records = $request->validated('records');
        $actor = $request->user('web')->getAuthIdentifier();
        $created = DB::transaction(function () use ($scope, $records, $actor, $history, $calendar): array {
            $this->context($scope, write: true);
            if ($calendar->isNonInstructional($scope['academic_year_id'], $scope['attendance_date'])) {
                $this->conflict('The date is a school holiday.');
            }
            $studentIds = array_column($records, 'student_id');
            $enrollments = $history->eligible(
                $scope['academic_year_id'], $scope['class_section_id'], $scope['attendance_date'], $studentIds,
                'Enrollment history does not establish attendance eligibility on this date.',
            );
            $rows = [];
            foreach ($records as $record) {
                $rows[] = [
                    'academic_year_id' => $scope['academic_year_id'], 'academic_term_id' => $scope['academic_term_id'],
                    'class_section_id' => $scope['class_section_id'], 'student_enrollment_id' => $enrollments[$record['student_id']],
                    'student_id' => $record['student_id'], 'attendance_date' => $scope['attendance_date'],
                    'status' => $record['status'], 'recorded_by_user_id' => $actor,
                ];
            }
            DB::table('public.daily_attendance_records')->insert($rows);

            return DB::table('public.daily_attendance_records')->where('attendance_date', $scope['attendance_date'])
                ->whereIn('student_id', $studentIds)->orderBy('student_id')->get()->all();
        });

        SendAbsenceAlerts::forAbsent('daily', $created);

        return $this->respond(array_map($this->present(...), $created), 201);
    }

    public function update(StudentAttendanceRequest $request, string $year, string $term, string $section, string $date, string $record): JsonResponse
    {
        $scope = $this->scope($year, $term, $section, $date);
        $id = $this->identifier($record);
        $status = $request->validated('status');
        $actor = $request->user('web')->getAuthIdentifier();
        $changed = false;
        $updated = DB::transaction(function () use ($scope, $id, $status, $actor, &$changed): object {
            $this->context($scope, write: true);
            $row = DB::table('public.daily_attendance_records')->where('class_section_id', $scope['class_section_id'])
                ->where('attendance_date', $scope['attendance_date'])->lockForUpdate()->find($id);
            abort_if($row === null, 404);
            if ($row->status !== $status) {
                DB::table('public.daily_attendance_corrections')->insert([
                    'daily_attendance_record_id' => $id, 'previous_status' => $row->status, 'new_status' => $status, 'corrected_by_user_id' => $actor,
                ]);
                DB::table('public.daily_attendance_records')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
                $row->status = $status;
                $changed = true;
            }

            return $row;
        });
        if ($changed) {
            SendAbsenceAlerts::forAbsent('daily', [$updated]);
        }

        return $this->respond($this->present($updated));
    }

    public function corrections(Request $request, string $year, string $term, string $section, string $date, string $record): JsonResponse
    {
        $filters = $this->listQuery($request);
        $scope = $this->scope($year, $term, $section, $date);
        $this->context($scope, write: false);
        $id = $this->identifier($record);
        abort_unless(DB::table('public.daily_attendance_records')->where('class_section_id', $scope['class_section_id'])
            ->where('attendance_date', $scope['attendance_date'])->where('id', $id)->exists(), 404);
        $query = DB::table('public.daily_attendance_corrections')->where('daily_attendance_record_id', $id);
        Keyset::apply($query, $filters['after_id'], 'public.daily_attendance_corrections', ['id' => 'asc']);

        return $this->page($query->get(), fn (object $row): array => [
            'id' => (string) $row->id, 'previous_status' => $row->previous_status, 'new_status' => $row->new_status,
            'corrected_by_user_id' => (string) $row->corrected_by_user_id, 'created_at' => CarbonImmutable::parse($row->created_at)->toIso8601String(),
        ]);
    }

    /** @return array{academic_year_id: int, academic_term_id: int, class_section_id: int, attendance_date: string} */
    private function scope(string $year, string $term, string $section, string $date): array
    {
        if (! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw ValidationException::withMessages(['date' => 'Supply a valid date in YYYY-MM-DD format.']);
        }

        return [
            'academic_year_id' => $this->identifier($year), 'academic_term_id' => $this->identifier($term),
            'class_section_id' => $this->identifier($section), 'attendance_date' => $date,
        ];
    }

    /**
     * The year, term and section must exist together, the date must fall inside both, and writes need an unlocked calendar.
     */
    private function context(array $scope, bool $write): void
    {
        $year = DB::table('public.academic_years')->where('id', $scope['academic_year_id']);
        $term = DB::table('public.academic_terms')->where('academic_year_id', $scope['academic_year_id'])->where('id', $scope['academic_term_id']);
        $section = DB::table('public.class_sections')->where('academic_year_id', $scope['academic_year_id'])->where('id', $scope['class_section_id']);
        if ($write) {
            $year->lockForUpdate();
            $term->lockForUpdate();
            $section->lockForUpdate();
        }
        $yearRow = $year->first();
        $termRow = $term->first();
        abort_if($yearRow === null || $termRow === null || $section->first() === null, 404);
        if ($write && ($yearRow->is_locked || $termRow->is_locked)) {
            $this->conflict('The academic year or term is locked.');
        }
        $date = $scope['attendance_date'];
        if ($date < max($yearRow->start_date, $termRow->start_date) || $date > min($yearRow->end_date, $termRow->end_date)) {
            throw ValidationException::withMessages(['date' => 'The attendance date must be within the academic year and term.']);
        }
    }

    private function present(object $row): array
    {
        return ['id' => (string) $row->id, 'student_id' => (string) $row->student_id, 'attendance_date' => $row->attendance_date, 'status' => $row->status];
    }
}
