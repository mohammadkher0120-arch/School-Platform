<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Rules for managing accounts and role membership.
 *
 * The school_admin role belongs to the bootstrap administrator created by school:provision-admin.
 * It can neither be granted nor revoked through the API, and its members cannot be disabled or
 * re-roled here. Other administrators receive a custom role with the permissions they need.
 */
class UserAdministration
{
    public function isProtected(User $user): bool
    {
        return $user->roles()->where('roles.name', Role::ADMINISTRATOR)->where('roles.is_system', true)->exists();
    }

    /**
     * @param  list<string>  $roleNames
     * @return list<int> The role IDs, in the order of the names.
     */
    public function assignableRoleIds(array $roleNames): array
    {
        $roles = Role::query()->whereIn('name', $roleNames)->get(['id', 'name', 'is_system'])->keyBy('name');
        $ids = [];
        foreach ($roleNames as $name) {
            $role = $roles->get($name);
            abort_if($role === null, 422, 'Unknown role.');
            abort_if($role->is_system || $role->name === Role::ADMINISTRATOR, 409, 'System roles cannot be assigned through the API.');
            $ids[] = (int) $role->getKey();
        }

        return $ids;
    }

    /**
     * Remove every browser session of the account, optionally keeping the current one.
     */
    public function revokeSessions(User $user, ?string $except = null): void
    {
        $query = DB::table('sessions')->where('user_id', $user->getKey());
        if ($except !== null) {
            $query->where('id', '!=', $except);
        }
        $query->delete();
    }
}
