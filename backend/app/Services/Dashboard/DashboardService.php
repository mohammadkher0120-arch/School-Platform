<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\EnrollmentStatus;
use App\Enums\GroupStatus;
use App\Enums\StudentStatus;
use App\Enums\Weekday;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Access\AccessScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures on the landing screen, tailored to who is asking: the administrator sees the institute, a teacher sees
 * their groups, a student sees their own courses.
 */
final class DashboardService
{
    public function __construct(private readonly AccessScope $scope) {}

    /**
     * @return array{perspective: string, metrics: array<string, mixed>}
     */
    public function for(User $user): array
    {
        $today = CarbonImmutable::today();

        return match (true) {
            $this->scope->managesAllGroups($user) => ['perspective' => 'institute_admin', 'metrics' => $this->institute($today)],
            $this->scope->teacherId($user) !== null => ['perspective' => 'teacher', 'metrics' => $this->teacher((int) $this->scope->teacherId($user), $today)],
            $this->scope->studentId($user) !== null => ['perspective' => 'student', 'metrics' => $this->student((int) $this->scope->studentId($user), $today)],
            default => ['perspective' => 'none', 'metrics' => []],
        };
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
