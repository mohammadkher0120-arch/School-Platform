<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

/**
 * Enrollment changes are made by the administrator. A completion certificate is read by its student and by whoever
 * runs the group.
 */
final class EnrollmentPolicy extends PermissionPolicy
{
    public function __construct(
        private readonly GroupPolicy $groups,
        private readonly AccessScope $scope,
    ) {}

    public function viewCertificate(User $user, Enrollment $enrollment): Response
    {
        if ($this->scope->studentId($user) === $enrollment->student_id) {
            return Response::allow();
        }

        return $user->hasPermission('students.view')
            ? $this->groups->runner($user, $enrollment->group, 'students.view')
            : Response::denyAsNotFound();
    }

    protected function readPermission(): string
    {
        return 'enrollments.manage';
    }

    protected function writePermission(): string
    {
        return 'enrollments.manage';
    }
}
