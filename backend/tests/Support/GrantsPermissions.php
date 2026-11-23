<?php

namespace Tests\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

trait GrantsPermissions
{
    /**
     * A user whose only role grants exactly the named permissions. Missing catalog rows are created.
     */
    protected function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'test-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $permission = Permission::query()->where('name', $name)->first()
                ?? Permission::query()->forceCreate(['name' => $name, 'group' => explode('.', $name)[0], 'display_name_ar' => 'صلاحية اختبار']);
            $role->permissions()->attach($permission);
        }

        return $user;
    }
}
