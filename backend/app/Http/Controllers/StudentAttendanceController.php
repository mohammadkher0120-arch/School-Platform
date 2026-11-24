<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudentAttendanceRequest;
use App\Jobs\SendAbsenceAlerts;
use App\Services\HistoricalSectionEnrollment;
use App\Services\SchoolCalendar;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StudentAttendanceController extends Controller
{
    public function index(string $year, string $term, string $section, string $date): JsonResponse
    {
        $scope = $this->scope($year, $term, $section, $date);
        $this->verifyContext($scope);
        $sessions = $this->sessions($scope)->orderBy('start_time')->orderBy('id')->get();
        $records = DB::table('public.student_attendance_records')->whereIn('attendance_session_id', $sessions->pluck('id'))
            ->orderBy('student_id')->get()->groupBy('attendance_session_id');

        return $this->response($sessions->map(fn (object $session): array => $this->sessionData($session) + [
            'records' => $records->get($session->id, collect())->map($this->recordData(...))->all(),
        ])->all());
    }

    public function store(StudentAttendanceRequest $request, HistoricalSectionEnrollment $history, SchoolCalendar $calendar, string $year, string $term, string $section, string $date, string $lesson): JsonResponse
    {
        $scope = $this->scope($year, $term, $section, $date);
        $lessonId = $this->id($lesson);
        $records = $request->validated('records');
        $actor = $request->user('web')->getAuthIdentifier();
        $data = DB::transaction(function () use ($scope, $lessonId, $records, $actor, $history, $calendar): array {
            $this->verifyContext($scope, write: true);
            $lesson = DB::table('public.weekly_timetable_entries')->where([
                'academic_year_id' => $scope['academic_year_id'], 'academic_term_id' => $scope['academic_term_id'],
                'class_section_id' => $scope['class_section_id'],
            ])->lock('for no key update nowait')->find($lessonId);
            abort_if($lesson === null, 404);
            $session = $this->sessions($scope)->where('weekly_timetable_entry_id', $lessonId)->first();
            if ($session === null) {
                $weekday = CarbonImmutable::parse($scope['attendance_date'])->isoWeekday();
                $this->conflictIf((int) $lesson->weekday !== $weekday, 'No lesson is scheduled on this date.');
                $assignment = DB::table('public.teacher_class_assignments')->find($lesson->teacher_class_assignment_id);
                $this->conflictIf(
                    $assignment === null || ! $assignment->is_active || $assignment->start_date > $scope['attendance_date']
                        || ($assignment->end_date !== null && $assignment->end_date < $scope['attendance_date']),
                    'The teacher assignment is not active on this date.',
                );
                $this->conflictIf($calendar->isNonInstructional($scope['academic_year_id'], $scope['attendance_date']), 'The date is a school holiday.');
                $id = DB::table('public.attendance_sessions')->insertGetId($scope + [
                    'weekly_timetable_entry_id' => $lessonId, 'school_period_id' => $lesson->school_period_id,
                    'teacher_class_assignment_id' => $lesson->teacher_class_assignment_id,
                    'teacher_id' => $lesson->teacher_id, 'subject_id' => $lesson->subject_id,
                    'start_time' => $lesson->start_time, 'end_time' => $lesson->end_time,
                    'recorded_by_user_id' => $actor,
                ]);
                $session = $this->sessions($scope)->find($id);
                abort_if($session === null, 500);
            }

            $studentIds = array_column($records, 'student_id');
            $enrollments = $history->eligible(
                $scope['academic_year_id'], $scope['class_section_id'], $scope['attendance_date'], $studentIds,
                'Enrollment history does not establish attendance eligibility on this date.',
            );
            $rows = [];
            foreach ($records as $record) {
                $student = $record['student_id'];
                $rows[] = [
                    'attendance_session_id' => $session->id, 'student_enrollment_id' => $enrollments[$student],
                    'student_id' => $student, 'academic_year_id' => $scope['academic_year_id'],
                    'class_section_id' => $scope['class_section_id'], 'status' => $record['status'], 'recorded_by_user_id' => $actor,
                ];
            }
            DB::table('public.student_attendance_records')->insert($rows);

            $saved = DB::table('public.student_attendance_records')->where('attendance_session_id', $session->id)
                ->whereIn('student_id', $studentIds)->orderBy('student_id')->get();

            return $this->sessionData($session) + ['records' => $saved->map($this->recordData(...))->all()];
        });

        SendAbsenceAlerts::forAbsent('lesson', array_map(fn (array $record): object => (object) $record, $data['records']));

        return $this->response($data, 201);
    }

    public function update(StudentAttendanceRequest $request, string $year, string $term, string $section, string $date, string $record): JsonResponse
    {
        $scope = $this->scope($year, $term, $section, $date);
        $id = $this->id($record);
        $status = $request->validated('status');
        $actor = $request->user('web')->getAuthIdentifier();
        $changed = false;
        $updated = DB::transaction(function () use ($scope, $id, $status, $actor, &$changed): object {
            $this->verifyContext($scope, write: true);
            $query = DB::table('public.student_attendance_records')->whereIn('attendance_session_id', $this->sessions($scope)->select('id'));
            $record = (clone $query)->lock('for no key update nowait')->find($id);
            abort_if($record === null, 404);
            if ($record->status !== $status) {
                DB::table('public.student_attendance_corrections')->insert([
                    'attendance_record_id' => $id, 'previous_status' => $record->status,
                    'new_status' => $status, 'corrected_by_user_id' => $actor,
                ]);
                $query->where('id', $id)->update(['status' => $status]);
                $record->status = $status;
                $changed = true;
            }

            return $record;
        });
        if ($changed) {
            SendAbsenceAlerts::forAbsent('lesson', [$updated]);
        }

        return $this->response($this->recordData($updated));
    }

    /**
     * The correction history of one lesson attendance record, oldest first.
     */
    public function corrections(Request $request, string $year, string $term, string $section, string $date, string $record): JsonResponse
    {
        $scope = $this->scope($year, $term, $section, $date);
        $this->verifyContext($scope);
        $id = $this->id($record);
        $exists = DB::table('public.student_attendance_records')->whereIn('attendance_session_id', $this->sessions($scope)->select('id'))->where('id', $id)->exists();
        abort_unless($exists, 404);
        $query = DB::table('public.student_attendance_corrections')->where('attendance_record_id', $id);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.student_attendance_corrections', ['id' => 'asc']);

        return response()->json(Keyset::page($query->get(), fn (object $row): array => [
            'id' => (string) $row->id, 'previous_status' => $row->previous_status, 'new_status' => $row->new_status,
            'corrected_by_user_id' => (string) $row->corrected_by_user_id, 'created_at' => CarbonImmutable::parse($row->created_at)->toIso8601String(),
        ]), 200, ['Cache-Control' => 'no-store, private']);
    }

    private function verifyContext(array $scope, bool $write = false): void
    {
        $year = DB::table('public.academic_years');
        $term = DB::table('public.academic_terms')->where('academic_year_id', $scope['academic_year_id']);
        $section = DB::table('public.class_sections')->where('academic_year_id', $scope['academic_year_id']);
        if ($write) {
            if (DB::scalar("select current_setting('transaction_isolation')") !== 'read committed') {
                throw new RuntimeException('Attendance requires READ COMMITTED isolation.');
            }
            $year->lock('for share nowait');
            $term->lock('for share nowait');
            $section->lock('for share nowait');
        }
        $year = $year->find($scope['academic_year_id']);
        $term = $term->find($scope['academic_term_id']);
        abort_if($year === null || $term === null || $section->find($scope['class_section_id']) === null, 404);
        $this->conflictIf($write && ($year->is_locked || $term->is_locked), 'The academic year or term is locked.');
        $date = $scope['attendance_date'];
        if ($date < max($year->start_date, $term->start_date) || $date > min($year->end_date, $term->end_date)) {
            throw ValidationException::withMessages(['date' => 'The attendance date must be within the academic year and term.']);
        }
    }

    private function scope(string $year, string $term, string $section, string $date): array
    {
        if (! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw ValidationException::withMessages(['date' => 'Supply a valid date in YYYY-MM-DD format.']);
        }

        return [
            'academic_year_id' => $this->id($year), 'academic_term_id' => $this->id($term),
            'class_section_id' => $this->id($section), 'attendance_date' => $date,
        ];
    }

    private function sessions(array $scope): Builder
    {
        return DB::table('public.attendance_sessions')->where($scope);
    }

    private function id(string $id): int
    {
        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($value === false, 404);

        return $value;
    }

    private function sessionData(object $session): array
    {
        return [
            'id' => (int) $session->id, 'weekly_timetable_entry_id' => (int) $session->weekly_timetable_entry_id,
            'attendance_date' => $session->attendance_date, 'school_period_id' => (int) $session->school_period_id,
            'teacher_class_assignment_id' => (int) $session->teacher_class_assignment_id,
            'teacher_id' => (int) $session->teacher_id, 'subject_id' => (int) $session->subject_id,
            'start_time' => substr($session->start_time, 0, 5), 'end_time' => substr($session->end_time, 0, 5),
        ];
    }

    private function recordData(object $record): array
    {
        return ['id' => (int) $record->id, 'student_id' => (int) $record->student_id, 'status' => $record->status];
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }

    private function conflictIf(bool $condition, string $message): void
    {
        if ($condition) {
            abort(response()->json(['message' => $message], 409, ['Cache-Control' => 'no-store, private']));
        }
    }
}
