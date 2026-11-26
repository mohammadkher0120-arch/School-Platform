<?php

declare(strict_types=1);

namespace Tests\Feature\Rbac;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Rbac\PermissionCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PermissionCatalogTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_three_system_roles_hold_exactly_their_configured_permissions(): void
    {
        foreach ((array) config('institute_rbac.roles') as $name => $definition) {
            $role = Role::query()->where('name', $name)->firstOrFail();
            $this->assertTrue($role->is_system);
            $granted = $role->permissions()->orderBy('name')->pluck('name')->all();
            $expected = $definition['permissions'];
            sort($expected);
            $this->assertSame($expected, $granted, "Role {$name}");
        }
        $this->assertSame(count((array) config('institute_rbac.permissions')), Permission::query()->count());
    }

    public function test_synchronizing_again_changes_nothing_and_repairs_drift(): void
    {
        $catalog = app(PermissionCatalog::class);
        $this->assertSame(['permissions_created' => 0, 'permissions_removed' => 0, 'roles_created' => 0, 'grants_changed' => 0], $catalog->sync());

        Permission::query()->create(['name' => 'legacy.permission', 'group' => 'legacy', 'display_name_ar' => 'قديمة']);
        Role::query()->where('name', Role::STUDENT)->firstOrFail()->permissions()->detach(Permission::query()->where('name', 'chat.use')->value('id'));

        $summary = $catalog->sync();
        $this->assertSame(1, $summary['permissions_removed']);
        $this->assertSame(1, $summary['grants_changed']);
        $this->assertDatabaseMissing('permissions', ['name' => 'legacy.permission']);
    }

    public function test_the_command_reports_success(): void
    {
        $this->artisan('institute:sync-permissions')->assertSuccessful();
    }

    public function test_students_never_hold_management_permissions(): void
    {
        $student = (array) config('institute_rbac.roles.student.permissions');
        foreach ($student as $permission) {
            $this->assertStringEndsNotWith('.manage', $permission);
        }
        $this->assertNotContains('students.view', $student);
        $this->assertNotContains('chat.moderate', $student);
    }
}
