<?php

namespace App\Policies;

use App\Models\ClassSection;
use App\Models\User;
use App\Services\TeachingScope;

/**
 * Object-level rules for section-scoped teaching data. A school-wide permission such as
 * academic.marks.manage always applies. The matching "_own" permission applies only to the
 * sections, subjects and lessons the teacher account is actively assigned to.
 */
class ClassSectionPolicy
{
    public function __construct(private readonly TeachingScope $scope) {}

    public function viewTimetables(User $user, ClassSection $section): bool
    {
        return $this->allowed($user, 'timetables', 'view', fn (): bool => $this->scope->teachesSection($user, $section));
    }

    /**
     * The timetable of one teacher: the school-wide permission, or the teacher's own schedule.
     */
    public function viewTeacherTimetable(User $user, int $teacherId): bool
    {
        return $user->hasPermission('academic.timetables.view')
            || ($user->hasPermission('academic.timetables.view_own') && $this->scope->teacherId($user) === $teacherId);
    }

    public function viewAttendance(User $user, ClassSection $section): bool
    {
        return $this->allowed($user, 'attendance', 'view', fn (): bool => $this->scope->teachesSection($user, $section));
    }

    /**
     * @param  int|null  $lessonId  The timetable lesson being recorded. A teacher may record only own lessons.
     */
    public function manageAttendance(User $user, ClassSection $section, ?int $lessonId = null): bool
    {
        return $this->allowed($user, 'attendance', 'manage', fn (): bool => $lessonId !== null
            && $this->scope->teachesLesson($user, $section, $lessonId));
    }

    public function viewDailyAttendance(User $user, ClassSection $section): bool
    {
        return $this->allowed($user, 'daily_attendance', 'view', fn (): bool => $this->scope->teachesSection($user, $section));
    }

    public function manageDailyAttendance(User $user, ClassSection $section): bool
    {
        return $this->allowed($user, 'daily_attendance', 'manage', fn (): bool => $this->scope->teachesSection($user, $section));
    }

    public function viewAssessments(User $user, ClassSection $section): bool
    {
        return $this->allowed($user, 'assessments', 'view', fn (): bool => $this->scope->teachesSection($user, $section));
    }

    public function manageAssessments(User $user, ClassSection $section, ?int $subjectId = null): bool
    {
        return $this->allowed($user, 'assessments', 'manage', fn (): bool => $subjectId !== null
            && $this->scope->teachesSection($user, $section, $subjectId));
    }

    public function viewMarks(User $user, ClassSection $section, ?int $subjectId = null): bool
    {
        return $this->allowed($user, 'marks', 'view', fn (): bool => $subjectId !== null
            && $this->scope->teachesSection($user, $section, $subjectId));
    }

    public function manageMarks(User $user, ClassSection $section, ?int $subjectId = null): bool
    {
        return $this->allowed($user, 'marks', 'manage', fn (): bool => $subjectId !== null
            && $this->scope->teachesSection($user, $section, $subjectId));
    }

    private function allowed(User $user, string $domain, string $action, callable $scoped): bool
    {
        $permission = "academic.{$domain}.{$action}";

        return $user->hasPermission($permission)
            || ($user->hasPermission($permission.'_own') && $scoped());
    }
}
