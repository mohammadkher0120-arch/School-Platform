<?php

declare(strict_types=1);

namespace App\Services\Timetable;

use App\Enums\EnrollmentStatus;
use App\Enums\GroupStatus;
use App\Enums\Weekday;
use App\Models\Exam;
use App\Models\Group;
use App\Models\HomeworkAssignment;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Support\InstituteClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A week of the account's groups: the meetings their weekly schedules produce, the exams and the homework deadlines.
 * Days are the institute's days.
 */
final class TimetableService
{
    public const DAYS = 7;

    public function __construct(private readonly AccessScope $scope) {}

    /**
     * @return array<string, mixed>
     */
    public function week(User $user, ?string $from): array
    {
        $zone = InstituteClock::timezone();
        $first = $from === null ? InstituteClock::today() : CarbonImmutable::parse($from, $zone)->startOfDay();
        $last = $first->addDays(self::DAYS - 1);
        $start = $first->utc();
        $end = $last->endOfDay()->utc();

        $groups = $this->groups($user)->with(['course:id,name', 'teacher:id,full_name'])->get();
        $byId = $groups->keyBy('id');
        $summary = static fn (Group $group): array => ['id' => $group->id, 'name' => $group->name, 'course_name' => $group->course->name];

        $days = [];
        $meetings = [];
        for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $weekday = Weekday::fromDayOfWeek($day->dayOfWeek)->value;
            $date = $day->toDateString();
            $days[] = ['date' => $date, 'weekday' => $weekday, 'is_today' => $date === InstituteClock::today()->toDateString()];
            foreach ($groups as $group) {
                if ($group->status !== GroupStatus::Active || $date < $group->start_date->toDateString() || $date > $group->end_date->toDateString()
                    || ! in_array($weekday, array_map(static fn ($value): string => $value instanceof Weekday ? $value->value : (string) $value, (array) $group->schedule_days), true)) {
                    continue;
                }
                $meetings[] = [
                    'date' => $date,
                    'start_time' => substr((string) $group->start_time, 0, 5),
                    'end_time' => substr((string) $group->end_time, 0, 5),
                    'room_name' => $group->room_name,
                    'teacher_name' => $group->teacher->full_name,
                    'group' => $summary($group),
                ];
            }
        }
        usort($meetings, static fn (array $a, array $b): int => [$a['date'], $a['start_time']] <=> [$b['date'], $b['start_time']]);

        $groupIds = $groups->modelKeys();
        $exams = Exam::query()->whereIn('group_id', $groupIds)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $online) => $online->where('mode', 'online')->where('opens_at', '<=', $end)->where('closes_at', '>=', $start))
                ->orWhere(fn (Builder $offline) => $offline->where('mode', 'offline')->whereBetween('exam_date', [$first->toDateString(), $last->toDateString()])))
            ->orderBy('exam_date')->orderBy('id')->get()
            ->map(fn (Exam $exam): array => [
                'id' => $exam->id,
                'title' => $exam->title,
                'mode' => $exam->mode->value,
                'date' => $exam->isOnline() ? $exam->opens_at?->setTimezone($zone)->toDateString() : $exam->exam_date->toDateString(),
                'exam_date' => $exam->exam_date->toDateString(),
                'opens_at' => $exam->opens_at?->toIso8601String(),
                'closes_at' => $exam->closes_at?->toIso8601String(),
                'duration_minutes' => $exam->duration_minutes,
                'group' => $summary($byId->get($exam->group_id)),
            ])->values()->all();

        $homework = HomeworkAssignment::query()->whereIn('group_id', $groupIds)->whereBetween('due_at', [$start, $end])
            ->orderBy('due_at')->orderBy('id')->get()
            ->map(fn (HomeworkAssignment $assignment): array => [
                'id' => $assignment->id,
                'title' => $assignment->title,
                'date' => $assignment->due_at->setTimezone($zone)->toDateString(),
                'due_at' => $assignment->due_at->toIso8601String(),
                'group' => $summary($byId->get($assignment->group_id)),
            ])->values()->all();

        return [
            'from' => $first->toDateString(),
            'to' => $last->toDateString(),
            'days' => $days,
            'meetings' => $meetings,
            'exams' => $exams,
            'homework' => $homework,
        ];
    }

    /**
     * The groups whose week the account follows: every group (administration), the groups taught (teacher), or the
     * groups attended now (student: an active enrollment, not a completed one).
     *
     * @return Builder<Group>
     */
    private function groups(User $user): Builder
    {
        $query = $this->scope->visibleGroups($user);
        if (! $this->scope->managesAllGroups($user) && $this->scope->teacherId($user) === null) {
            $studentId = $this->scope->studentId($user) ?? 0;
            $query->whereHas('enrollments', fn (Builder $enrollments) => $enrollments->where('student_id', $studentId)->where('status', EnrollmentStatus::Active->value));
        }

        return $query;
    }
}
