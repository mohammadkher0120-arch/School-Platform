<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

trait GrantsPermissions
{
    /**
     * A user whose only role grants exactly the named catalog permissions.
     */
    protected function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'test-'.Str::lower(Str::random(12)), 'display_name_ar' => 'دور اختبار']);
        $role->permissions()->attach(Permission::query()->whereIn('name', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }
}
