<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Policies for resources whose access depends on a permission alone, with no per-record scope: courses, teachers,
 * users, roles, enrollments and the institute profile. Each model's policy class extends this with its permissions.
 */
abstract class PermissionPolicy
{
    /** The permission needed to read the resource. */
    abstract protected function readPermission(): string;

    /** The permission needed to change the resource. */
    abstract protected function writePermission(): string;

    public function viewAny(User $user): Response
    {
        return $this->check($user, $this->readPermission());
    }

    public function view(User $user, mixed $record = null): Response
    {
        return $this->check($user, $this->readPermission());
    }

    public function create(User $user): Response
    {
        return $this->check($user, $this->writePermission());
    }

    public function update(User $user, mixed $record = null): Response
    {
        return $this->check($user, $this->writePermission());
    }

    public function delete(User $user, mixed $record = null): Response
    {
        return $this->check($user, $this->writePermission());
    }

    private function check(User $user, string $permission): Response
    {
        return $user->hasPermission($permission) ? Response::allow() : Response::deny();
    }
}
