<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Resolves what a teacher account may touch from that teacher's active class assignments.
 */
class TeachingScope
{
    /** @var array<int, int|null> */
    private array $teachers = [];

    /**
     * The profile ID of the active teacher linked to the account, or null when the account is not a teacher.
     */
    public function teacherId(User $user): ?int
    {
        $key = (int) $user->getKey();
        if (! array_key_exists($key, $this->teachers)) {
            $id = DB::table('public.teachers')->where('user_id', $key)->where('is_active', true)
                ->whereNull('deleted_at')->value('id');
            $this->teachers[$key] = $id === null ? null : (int) $id;
        }

        return $this->teachers[$key];
    }

    /**
     * Whether the teacher holds an active assignment in the section, optionally for one subject.
     */
    public function teachesSection(User $user, ClassSection $section, ?int $subjectId = null): bool
    {
        $teacher = $this->teacherId($user);
        if ($teacher === null) {
            return false;
        }

        $query = DB::table('public.teacher_class_assignments')->where('teacher_id', $teacher)
            ->where('academic_year_id', $section->academic_year_id)->where('class_section_id', $section->getKey())
            ->where('is_active', true);
        if ($subjectId !== null) {
            $query->where('subject_id', $subjectId);
        }

        return $query->exists();
    }

    /**
     * Whether the timetable lesson of the section belongs to the teacher through a still active assignment.
     */
    public function teachesLesson(User $user, ClassSection $section, int $lessonId): bool
    {
        $teacher = $this->teacherId($user);
        if ($teacher === null) {
            return false;
        }

        return DB::table('public.weekly_timetable_entries as lesson')
            ->join('public.teacher_class_assignments as assignment', 'assignment.id', '=', 'lesson.teacher_class_assignment_id')
            ->where('lesson.id', $lessonId)->where('lesson.class_section_id', $section->getKey())
            ->where('lesson.academic_year_id', $section->academic_year_id)->where('lesson.teacher_id', $teacher)
            ->where('assignment.is_active', true)->exists();
    }
}
