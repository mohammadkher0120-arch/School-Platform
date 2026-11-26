<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\EnrollmentStatus;
use App\Models\Group;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Answers whose data an account may reach. Permissions say which kind of action a role may take; this class says on
 * which groups and students. Bound per request, so the linked profile ids are read once.
 *
 * - groups.manage holds every group (the institute administrator).
 * - A teacher reaches the groups whose teacher_id is their active teacher profile.
 * - A student reaches the groups where they hold an active or completed enrollment.
 */
final class AccessScope
{
    /** @var array<int, int|null> */
    private array $teacherIds = [];

    /** @var array<int, int|null> */
    private array $studentIds = [];

    public function managesAllGroups(User $user): bool
    {
        return $user->hasPermission('groups.manage');
    }

    /**
     * The id of the active teacher profile linked to the account, if any.
     */
    public function teacherId(User $user): ?int
    {
        if (! array_key_exists($user->id, $this->teacherIds)) {
            $id = Teacher::query()->where('user_id', $user->id)->where('is_active', true)->value('id');
            $this->teacherIds[$user->id] = $id === null ? null : (int) $id;
        }

        return $this->teacherIds[$user->id];
    }

    /**
     * The id of the student profile linked to the account, if any.
     */
    public function studentId(User $user): ?int
    {
        if (! array_key_exists($user->id, $this->studentIds)) {
            $id = Student::query()->where('user_id', $user->id)->value('id');
            $this->studentIds[$user->id] = $id === null ? null : (int) $id;
        }

        return $this->studentIds[$user->id];
    }

    public function teachesGroup(User $user, Group $group): bool
    {
        $teacherId = $this->teacherId($user);

        return $teacherId !== null && $group->teacher_id === $teacherId;
    }

    public function attendsGroup(User $user, Group $group): bool
    {
        $studentId = $this->studentId($user);

        return $studentId !== null && $group->enrollments()
            ->where('student_id', $studentId)
            ->whereIn('status', self::accessStatuses())
            ->exists();
    }

    /**
     * Whether the account may open the group at all.
     */
    public function canSeeGroup(User $user, Group $group): bool
    {
        return $this->managesAllGroups($user) || $this->teachesGroup($user, $group) || $this->attendsGroup($user, $group);
    }

    /**
     * Whether the account runs the group: the administrator or the group's own teacher.
     */
    public function canRunGroup(User $user, Group $group): bool
    {
        return $this->managesAllGroups($user) || $this->teachesGroup($user, $group);
    }

    /**
     * Whether the account's student profile holds an active enrollment in the group: the condition for handing in work.
     */
    public function activelyAttends(User $user, Group $group): bool
    {
        $studentId = $this->studentId($user);

        return $studentId !== null && $group->activeEnrollments()->where('student_id', $studentId)->exists();
    }

    /**
     * The student whose own records the viewer is limited to, or null when the viewer runs the group and sees all.
     */
    public function restrictedStudentId(User $user, Group $group): ?int
    {
        return $this->canRunGroup($user, $group) ? null : $this->studentId($user);
    }

    /**
     * Every group the account may open.
     *
     * @return Builder<Group>
     */
    public function visibleGroups(User $user): Builder
    {
        $query = Group::query();
        if ($this->managesAllGroups($user)) {
            return $query;
        }

        $teacherId = $this->teacherId($user);
        $studentId = $this->studentId($user);

        return $query->where(function (Builder $scope) use ($teacherId, $studentId): void {
            $scope->whereRaw('false');
            if ($teacherId !== null) {
                $scope->orWhere('teacher_id', $teacherId);
            }
            if ($studentId !== null) {
                $scope->orWhereHas('enrollments', fn (Builder $enrollments) => $enrollments
                    ->where('student_id', $studentId)
                    ->whereIn('status', self::accessStatuses()));
            }
        });
    }

    /**
     * The students whose records the account may read: all of them for student managers, otherwise the students
     * with an active or completed enrollment in a group the account teaches.
     *
     * @return Builder<Student>
     */
    public function visibleStudents(User $user): Builder
    {
        $query = Student::query();
        if ($user->hasPermission('students.manage')) {
            return $query;
        }

        $teacherId = $this->teacherId($user);
        if ($teacherId === null) {
            return $query->whereRaw('false');
        }

        return $query->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
            ->whereIn('status', self::accessStatuses())
            ->whereHas('group', fn (Builder $groups) => $groups->where('teacher_id', $teacherId)));
    }

    /**
     * @return list<string>
     */
    public static function accessStatuses(): array
    {
        return [EnrollmentStatus::Active->value, EnrollmentStatus::Completed->value];
    }
}
