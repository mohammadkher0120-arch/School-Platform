<?php

namespace App\Services\Announcements;

use Illuminate\Database\Query\Builder;

/**
 * Who sees an announcement. An announcement reaches a user when it is published, not expired, and the user is
 * in its audience:
 *
 *  - school: every signed-in user.
 *  - guardians: users linked to an active guardian profile.
 *  - grade_level and class_section: guardians of a student with an active enrollment in the grade or section,
 *    the student's own account, and teachers with an active assignment in the grade or section.
 */
class AnnouncementAudience
{
    /**
     * Restrict an announcements query (aliased "announcement") to those that currently reach the user.
     */
    public function reaching(Builder $query, int $userId): Builder
    {
        return $this->active($query)->where(function (Builder $audience) use ($userId): void {
            $audience->where('announcement.audience', 'school')
                ->orWhere(fn (Builder $guardians) => $guardians->where('announcement.audience', 'guardians')->whereExists($this->guardianProfiles($userId)))
                ->orWhere(fn (Builder $grade) => $grade->where('announcement.audience', 'grade_level')->where(fn (Builder $either) => $either
                    ->whereExists($this->enrolled($userId, 'grade_level_id', 'announcement.grade_level_id'))
                    ->orWhereExists($this->teaching($userId, 'grade_level_id', 'announcement.grade_level_id'))))
                ->orWhere(fn (Builder $section) => $section->where('announcement.audience', 'class_section')->where(fn (Builder $either) => $either
                    ->whereExists($this->enrolled($userId, 'class_section_id', 'announcement.class_section_id'))
                    ->orWhereExists($this->teaching($userId, 'class_section_id', 'announcement.class_section_id'))));
        });
    }

    public function active(Builder $query): Builder
    {
        // The database clock decides, so the window does not depend on the session time zone.
        return $query->whereRaw('announcement.publish_at <= now()')->whereRaw('(announcement.expires_at is null or announcement.expires_at > now())');
    }

    private function guardianProfiles(int $userId): \Closure
    {
        return fn (Builder $query) => $query->from('public.guardians as guardian')->selectRaw('1')
            ->where('guardian.user_id', $userId)->where('guardian.is_active', true)->whereNull('guardian.deleted_at');
    }

    /**
     * An active enrollment, in the column's grade or section, of a student whose guardian or own account is the user.
     */
    private function enrolled(int $userId, string $column, string $target): \Closure
    {
        return fn (Builder $query) => $query->from('public.student_enrollments as enrollment')->selectRaw('1')
            ->whereColumn("enrollment.$column", $target)->where('enrollment.status', 'active')
            ->whereIn('enrollment.student_id', function (Builder $students) use ($userId): void {
                $students->from('public.students as own')->select('own.id')->where('own.user_id', $userId)->whereNull('own.deleted_at')
                    ->union(
                        $students->newQuery()->from('public.guardian_student as link')->select('link.student_id')
                            ->join('public.guardians as guardian', 'guardian.id', '=', 'link.guardian_id')
                            ->where('guardian.user_id', $userId)->where('guardian.is_active', true)->whereNull('guardian.deleted_at')->where('link.is_active', true),
                    );
            });
    }

    private function teaching(int $userId, string $column, string $target): \Closure
    {
        return fn (Builder $query) => $query->from('public.teacher_class_assignments as assignment')->selectRaw('1')
            ->join('public.teachers as teacher', 'teacher.id', '=', 'assignment.teacher_id')
            ->whereColumn("assignment.$column", $target)->where('assignment.is_active', true)->where('teacher.user_id', $userId)->whereNull('teacher.deleted_at');
    }
}
