<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\EnrollmentStatus;
use App\Exceptions\ConflictException;
use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamMark;
use App\Models\Group;
use App\Models\GroupSession;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Services\Exams\AttemptFinalizer;
use App\Services\Groups\GroupRoster;
use App\Services\Groups\RosterEntry;
use App\Support\InstituteClock;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Transcripts, per-group spreadsheets and completion certificates.
 *
 * A transcript is an official record: it counts only results the teacher published. The group spreadsheets are for
 * the people who run the group and show every recorded result.
 */
final class ReportService
{
    private const ATTENDANCE_WORDS = ['present' => 'حاضر', 'late' => 'متأخر', 'absent' => 'غائب', 'excused' => 'معذور'];

    public function __construct(
        private readonly GroupRoster $roster,
        private readonly AttemptFinalizer $finalizer,
    ) {}

    /**
     * The student's results group by group: published homework grades, published exam results, attendance counts and
     * percentages. A teacher sees only the groups they teach.
     *
     * @return array<string, mixed>
     */
    public function transcript(Student $student, ?int $onlyTeacherId): array
    {
        // Attempts whose time ran out count as handed in.
        $this->finalizer->finalizeExpired(null, $student->id);
        $enrollments = Enrollment::query()
            ->where('student_id', $student->id)
            ->with(['group.course:id,name,code,duration_hours', 'group.teacher:id,full_name'])
            ->when($onlyTeacherId !== null, fn ($query) => $query->whereHas('group', fn ($groups) => $groups->where('teacher_id', $onlyTeacherId)))
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->get();

        $groups = $enrollments->map(fn (Enrollment $enrollment): array => $this->groupRecord($enrollment, $student))->values()->all();
        $scored = collect($groups)->flatMap(fn (array $group): array => [...$group['homework'], ...$group['exams']])->filter(fn (array $item): bool => $item['score'] !== null && $item['max_score'] !== null);

        return [
            'student' => ['id' => $student->id, 'student_number' => $student->student_number, 'full_name' => $student->full_name, 'status' => $student->status->value],
            'generated_at' => now()->toIso8601String(),
            'overall_percentage' => $this->percentage($scored),
            'groups' => $groups,
        ];
    }

    /**
     * Attendance of every student of the group at every session, as a spreadsheet (CSV, UTF-8 with BOM for Excel).
     */
    public function attendanceSheet(Group $group): StreamedResponse
    {
        $sessions = GroupSession::query()->where('group_id', $group->id)->orderBy('session_date')->orderBy('id')->get();
        $records = AttendanceRecord::query()->whereIn('session_id', $sessions->modelKeys())->get()->groupBy('student_id');
        $rows = array_map(function (RosterEntry $entry) use ($sessions, $records): array {
            $own = ($records->get($entry->student->id) ?? collect())->keyBy('session_id');
            $cells = $sessions->map(fn (GroupSession $session): string => self::ATTENDANCE_WORDS[$own->get($session->id)?->status->value] ?? '')->all();
            $counts = collect(array_keys(self::ATTENDANCE_WORDS))->map(fn (string $status): int => $own->filter(fn (AttendanceRecord $record): bool => $record->status->value === $status)->count())->all();

            return [$entry->student->student_number, $entry->student->full_name, ...$cells, ...$counts];
        }, $this->roster->build($group, collect()));

        $header = ['الرقم', 'الطالب', ...$sessions->map(fn (GroupSession $session): string => $session->session_date->toDateString())->all(), ...array_values(self::ATTENDANCE_WORDS)];

        return $this->csv('حضور - '.$group->name.'.csv', $header, $rows);
    }

    /**
     * Every recorded grade of the group (published or not), one row per student, as a spreadsheet.
     */
    public function gradesSheet(Group $group): StreamedResponse
    {
        $this->finalizer->finalizeExpired($group->id);
        $homework = HomeworkAssignment::query()->where('group_id', $group->id)->orderBy('due_at')->orderBy('id')->get();
        $exams = Exam::query()->where('group_id', $group->id)->orderBy('exam_date')->orderBy('id')->get();
        $submissions = HomeworkSubmission::query()->whereIn('assignment_id', $homework->modelKeys())->whereNotNull('graded_at')->get()->groupBy('student_id');
        $marks = ExamMark::query()->whereIn('exam_id', $exams->modelKeys())->get()->groupBy('student_id');
        $attempts = ExamAttempt::query()->whereIn('exam_id', $exams->modelKeys())->whereNotNull('graded_at')->get()->groupBy('student_id');

        $rows = array_map(function (RosterEntry $entry) use ($homework, $exams, $submissions, $marks, $attempts): array {
            $id = $entry->student->id;
            $ownSubmissions = ($submissions->get($id) ?? collect())->keyBy('assignment_id');
            $ownMarks = ($marks->get($id) ?? collect())->keyBy('exam_id');
            $ownAttempts = ($attempts->get($id) ?? collect())->keyBy('exam_id');
            $scored = collect();
            $cells = [];
            foreach ($homework as $assignment) {
                $score = $ownSubmissions->get($assignment->id)?->score;
                $cells[] = $score ?? '';
                if ($score !== null && $assignment->max_score !== null) {
                    $scored->push(['score' => $score, 'max_score' => $assignment->max_score]);
                }
            }
            foreach ($exams as $exam) {
                [$score, $absent] = $exam->isOnline()
                    ? [$ownAttempts->get($exam->id)?->score, false]
                    : [$ownMarks->get($exam->id)?->score, (bool) $ownMarks->get($exam->id)?->is_absent];
                $cells[] = $absent ? 'غائب' : ($score ?? '');
                if ($score !== null || $absent) {
                    $scored->push(['score' => $score ?? '0', 'max_score' => $exam->max_score]);
                }
            }
            $percentage = $this->percentage($scored);

            return [$entry->student->student_number, $entry->student->full_name, ...$cells, $percentage === null ? '' : $percentage.'%'];
        }, $this->roster->build($group, collect()));

        $header = [
            'الرقم', 'الطالب',
            ...$homework->map(fn (HomeworkAssignment $assignment): string => 'وظيفة: '.$assignment->title.($assignment->max_score === null ? '' : ' (من '.$this->number($assignment->max_score).')'))->all(),
            ...$exams->map(fn (Exam $exam): string => 'امتحان: '.$exam->title.' (من '.$this->number($exam->max_score).')')->all(),
            'النسبة',
        ];

        return $this->csv('درجات - '.$group->name.'.csv', $header, $rows);
    }

    /**
     * What a completion certificate states. Only a completed enrollment has one.
     *
     * @return array<string, mixed>
     */
    public function certificate(Enrollment $enrollment): array
    {
        if ($enrollment->status !== EnrollmentStatus::Completed) {
            throw new ConflictException('A certificate is issued for a completed enrollment only.', 'enrollment_not_completed', ['enrollment_id' => $enrollment->id]);
        }
        $enrollment->loadMissing(['student', 'group.course', 'group.teacher']);
        $record = $this->groupRecord($enrollment, $enrollment->student);
        $completedOn = $enrollment->updated_at?->setTimezone(InstituteClock::timezone())->toDateString() ?? $enrollment->group->end_date->toDateString();

        return [
            'certificate_number' => 'CERT-'.$enrollment->enrolled_at->format('Y').'-'.str_pad((string) $enrollment->id, 6, '0', STR_PAD_LEFT),
            'student' => ['id' => $enrollment->student->id, 'student_number' => $enrollment->student->student_number, 'full_name' => $enrollment->student->full_name],
            'course' => ['name' => $enrollment->group->course->name, 'code' => $enrollment->group->course->code, 'duration_hours' => $enrollment->group->course->duration_hours],
            'group' => ['id' => $enrollment->group->id, 'name' => $enrollment->group->name],
            'teacher_name' => $enrollment->group->teacher->full_name,
            'started_on' => $enrollment->enrolled_at->toDateString(),
            'completed_on' => $completedOn,
            'percentage' => $record['percentage'],
            'attendance' => $record['attendance'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function groupRecord(Enrollment $enrollment, Student $student): array
    {
        $group = $enrollment->group;
        $homework = HomeworkAssignment::query()->where('group_id', $group->id)->orderBy('due_at')->orderBy('id')
            ->with(['submissions' => fn ($own) => $own->where('student_id', $student->id)])->get()
            ->map(function (HomeworkAssignment $assignment): array {
                $submission = $assignment->submissions->first();
                $published = $assignment->resultsPublished() && $submission?->isGraded();

                return [
                    'id' => $assignment->id,
                    'title' => $assignment->title,
                    'max_score' => $assignment->max_score,
                    'score' => $published ? $submission->score : null,
                    'state' => $published ? 'graded' : ($submission !== null ? 'submitted' : 'not_submitted'),
                ];
            })->all();

        $exams = Exam::query()->where('group_id', $group->id)->orderBy('exam_date')->orderBy('id')
            ->with(['marks' => fn ($own) => $own->where('student_id', $student->id), 'attempts' => fn ($own) => $own->where('student_id', $student->id)])->get()
            ->map(function (Exam $exam): array {
                $mark = $exam->marks->first();
                $attempt = $exam->attempts->first();
                $published = $exam->resultsPublished();
                $absent = $published && ! $exam->isOnline() && $mark?->is_absent === true;
                $score = ! $published ? null : ($exam->isOnline() ? ($attempt?->isGraded() ? $attempt->score : null) : ($absent ? '0.00' : $mark?->score));

                return [
                    'id' => $exam->id,
                    'title' => $exam->title,
                    'mode' => $exam->mode->value,
                    'date' => $exam->exam_date->toDateString(),
                    'max_score' => $exam->max_score,
                    'score' => $score,
                    'is_absent' => $absent,
                ];
            })->all();

        $counts = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->whereHas('session', fn ($sessions) => $sessions->where('group_id', $group->id))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $attendance = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0];
        foreach ($counts as $status => $total) {
            $attendance[$status] = (int) $total;
        }
        $attendance['sessions'] = array_sum($attendance);
        $attendance['rate'] = $attendance['sessions'] === 0 ? null : round(100 * ($attendance['present'] + $attendance['late']) / $attendance['sessions'], 1);

        $scored = collect([...$homework, ...$exams])->filter(fn (array $item): bool => $item['score'] !== null && $item['max_score'] !== null);

        return [
            'enrollment_id' => $enrollment->id,
            'enrollment_status' => $enrollment->status->value,
            'enrolled_at' => $enrollment->enrolled_at->toDateString(),
            'group' => ['id' => $group->id, 'name' => $group->name, 'start_date' => $group->start_date->toDateString(), 'end_date' => $group->end_date->toDateString()],
            'course' => ['name' => $group->course->name, 'code' => $group->course->code],
            'teacher_name' => $group->teacher->full_name,
            'homework' => $homework,
            'exams' => $exams,
            'attendance' => $attendance,
            'percentage' => $this->percentage($scored),
        ];
    }

    /**
     * Total score over total maximum, as a percentage with one decimal, or null with nothing scored.
     *
     * @param  Collection<int, array{score: string|null, max_score: string|null}>  $items
     */
    private function percentage(Collection $items): ?float
    {
        $maximum = $items->sum(fn (array $item): float => (float) $item['max_score']);

        return $maximum <= 0 ? null : round(100 * $items->sum(fn (array $item): float => (float) $item['score']) / $maximum, 1);
    }

    private function number(string $value): string
    {
        return rtrim(rtrim($value, '0'), '.');
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<string|int|float>>  $rows
     */
    private function csv(string $filename, array $header, array $rows): StreamedResponse
    {
        $name = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $filename) ?? '') ?: 'report.csv';

        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            // The byte order mark makes Excel read the Arabic text as UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(static fn ($cell): string => (string) $cell, $row), escape: '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
