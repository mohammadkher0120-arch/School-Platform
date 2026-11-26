<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Student;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class StudentPolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): Response
    {
        return $user->hasPermission('students.view') ? Response::allow() : Response::deny();
    }

    /**
     * Student managers read every record, teachers read their own groups' students, and a student reads their own.
     */
    public function view(User $user, Student $student): Response
    {
        if ($this->scope->studentId($user) === $student->id) {
            return Response::allow();
        }
        if (! $user->hasPermission('students.view')) {
            return Response::deny();
        }

        return $this->scope->visibleStudents($user)->whereKey($student->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): Response
    {
        return $user->hasPermission('students.manage') ? Response::allow() : Response::deny();
    }

    public function update(User $user, Student $student): Response
    {
        return $this->create($user);
    }

    public function archive(User $user, Student $student): Response
    {
        return $this->create($user);
    }
}
