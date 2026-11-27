<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\EnrollmentStatus;
use App\Enums\GroupStatus;
use App\Enums\StudentStatus;
use App\Enums\Weekday;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Group;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Finance\Money;
use App\Services\Finance\StudentAccountService;
use App\Services\Notifications\NotificationService;
use App\Support\InstituteClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The figures on the landing screen, tailored to who is asking: the administrator sees the institute, a teacher sees
 * their groups, a student sees their own courses.
 */
final class DashboardService
{
    public function __construct(
        private readonly AccessScope $scope,
        private readonly NotificationService $notifications,
        private readonly StudentAccountService $accounts,
    ) {}

    /**
     * @return array{perspective: string, metrics: array<string, mixed>}
     */
    public function for(User $user): array
    {
        $today = InstituteClock::today();

        $view = match (true) {
            $this->scope->managesAllGroups($user) => ['perspective' => 'institute_admin', 'metrics' => $this->institute($today)],
            $this->scope->teacherId($user) !== null => ['perspective' => 'teacher', 'metrics' => $this->teacher((int) $this->scope->teacherId($user), $today)],
            $this->scope->studentId($user) !== null => ['perspective' => 'student', 'metrics' => $this->student((int) $this->scope->studentId($user), $today)],
            default => ['perspective' => 'none', 'metrics' => []],
        };
        $view['metrics']['unread_notifications'] = $this->notifications->unreadCount($user);

        return $view;
    }

    /**
     * @return array<string, mixed>
     */
    private function institute(CarbonImmutable $today): array
    {
        return [
            'active_students' => Student::query()->where('status', StudentStatus::Active->value)->count(),
            'active_teachers' => Teacher::query()->where('is_active', true)->count(),
            'active_courses' => Course::query()->where('is_active', true)->count(),
            'running_groups' => Group::query()->whereIn('status', [GroupStatus::Planned->value, GroupStatus::Active->value])->count(),
            'active_enrollments' => Enrollment::query()->where('status', EnrollmentStatus::Active->value)->count(),
            'groups_meeting_today' => $this->meetingOn(Group::query(), $today)->count(),
            'finance' => $this->finance($today),
        ];
    }

    /**
     * @return array{invoiced: string, collected: string, outstanding: string, overdue_invoices: int}
     */
    private function finance(CarbonImmutable $today): array
    {
        $totals = DB::selectOne(<<<'SQL'
            SELECT
                COALESCE((SELECT sum(total_amount) FROM invoices WHERE status <> 'void'), 0) AS invoiced,
                COALESCE((SELECT sum(amount) FROM payments), 0) - COALESCE((SELECT sum(amount) FROM refunds), 0) AS collected,
                COALESCE((SELECT sum(total_amount - invoice_net_paid(id)) FROM invoices WHERE status IN ('issued', 'partially_paid')), 0) AS outstanding,
                (SELECT count(*) FROM invoices WHERE status IN ('issued', 'partially_paid') AND due_date < :today) AS overdue
            SQL, ['today' => $today->toDateString()]);

        return [
            'invoiced' => Money::format(Money::of($totals->invoiced)),
            'collected' => Money::format(Money::of($totals->collected)),
            'outstanding' => Money::format(Money::of($totals->outstanding)),
            'overdue_invoices' => (int) $totals->overdue,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function teacher(int $teacherId, CarbonImmutable $today): array
    {
        $groups = Group::query()->where('teacher_id', $teacherId);

        return [
            'running_groups' => (clone $groups)->whereIn('status', [GroupStatus::Planned->value, GroupStatus::Active->value])->count(),
            'active_students' => Enrollment::query()->where('status', EnrollmentStatus::Active->value)
                ->whereIn('group_id', (clone $groups)->select('id'))->distinct()->count('student_id'),
            'groups_meeting_today' => $this->summaries($this->meetingOn(clone $groups, $today)),
            'submissions_to_grade' => HomeworkSubmission::query()->whereNull('graded_at')
                ->whereHas('assignment', fn (Builder $q) => $q->whereIn('group_id', (clone $groups)->select('id')))->count(),
            'attempts_to_grade' => ExamAttempt::query()->whereNotNull('submitted_at')->whereNull('graded_at')
                ->whereHas('exam', fn (Builder $q) => $q->whereIn('group_id', (clone $groups)->select('id')))->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function student(int $studentId, CarbonImmutable $today): array
    {
        $groups = Group::query()->whereHas('enrollments', fn (Builder $q) => $q
            ->where('student_id', $studentId)->where('status', EnrollmentStatus::Active->value));

        return [
            'active_groups' => (clone $groups)->count(),
            'groups_meeting_today' => $this->summaries($this->meetingOn(clone $groups, $today)),
            'homework_due' => HomeworkAssignment::query()
                ->whereIn('group_id', (clone $groups)->select('id'))
                ->where('due_at', '>=', CarbonImmutable::now())
                ->whereDoesntHave('submissions', fn (Builder $q) => $q->where('student_id', $studentId))
                ->count(),
            // Online exams open right now that the student has not handed in.
            'exams_open' => Exam::query()
                ->whereIn('group_id', (clone $groups)->select('id'))
                ->where('mode', 'online')
                ->where('opens_at', '<=', CarbonImmutable::now())
                ->where('closes_at', '>', CarbonImmutable::now())
                ->whereDoesntHave('attempts', fn (Builder $q) => $q->where('student_id', $studentId)->whereNotNull('submitted_at'))
                ->count(),
            'balance' => $this->accounts->summary(Student::query()->findOrFail($studentId))['balance'],
        ];
    }

    /**
     * Active groups whose dates include the day and whose weekly schedule meets on it.
     *
     * @param  Builder<Group>  $groups
     * @return Builder<Group>
     */
    private function meetingOn(Builder $groups, CarbonImmutable $day): Builder
    {
        return $groups->where('status', GroupStatus::Active->value)
            ->whereDate('start_date', '<=', $day)
            ->whereDate('end_date', '>=', $day)
            ->whereJsonContains('schedule_days', Weekday::fromDayOfWeek($day->dayOfWeek)->value);
    }

    /**
     * @param  Builder<Group>  $groups
     * @return list<array<string, mixed>>
     */
    private function summaries(Builder $groups): array
    {
        return $groups->with('course:id,name')->orderBy('start_time')->get()->map(static fn (Group $group): array => [
            'id' => $group->id,
            'name' => $group->name,
            'course_name' => $group->course->name,
            'start_time' => substr($group->start_time, 0, 5),
            'end_time' => substr($group->end_time, 0, 5),
            'room_name' => $group->room_name,
        ])->values()->all();
    }
}
