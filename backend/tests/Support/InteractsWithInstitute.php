<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Role;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;

/**
 * Builds the three kinds of account and the records they work with. The roles come from the permission catalog that
 * school:test-migrate synchronizes, so these accounts hold exactly the production grants.
 */
trait InteractsWithInstitute
{
    protected function admin(): User
    {
        return User::factory()->withRole(Role::ADMIN)->create();
    }

    /**
     * @return array{0: User, 1: Teacher}
     */
    protected function teacherAccount(): array
    {
        $user = User::factory()->withRole(Role::TEACHER)->create();

        return [$user, Teacher::factory()->create(['user_id' => $user->id, 'full_name' => $user->name])];
    }

    /**
     * @return array{0: User, 1: Student}
     */
    protected function studentAccount(): array
    {
        $user = User::factory()->withRole(Role::STUDENT)->create();

        return [$user, Student::factory()->create(['user_id' => $user->id, 'full_name' => $user->name])];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function groupOf(Teacher $teacher, array $attributes = []): Group
    {
        return Group::factory()->create($attributes + ['teacher_id' => $teacher->id, 'course_id' => $attributes['course_id'] ?? Course::factory()->create()->id]);
    }

    protected function enroll(Student $student, Group $group, string $status = 'active'): Enrollment
    {
        return Enrollment::factory()->create([
            'student_id' => $student->id,
            'group_id' => $group->id,
            'status' => $status,
            'withdrawn_at' => $status === 'withdrawn' ? now()->toDateString() : null,
        ]);
    }
}
