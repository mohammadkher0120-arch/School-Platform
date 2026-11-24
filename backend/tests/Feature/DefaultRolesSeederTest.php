<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DefaultRolesSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DefaultRolesSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_creates_the_default_roles_with_only_installed_permissions(): void
    {
        $this->permission('academic.marks.view_own');
        $this->permission('academic.students.view');

        $this->seed(DefaultRolesSeeder::class);

        foreach (['teacher', 'registrar', 'accountant', 'guardian', 'student'] as $name) {
            $this->assertDatabaseHas('roles', ['name' => $name, 'is_system' => false]);
        }
        $this->assertSame(['academic.marks.view_own'], Role::query()->where('name', 'teacher')->sole()->permissions()->pluck('name')->all());
        $this->assertSame(['academic.students.view'], Role::query()->where('name', 'registrar')->sole()->permissions()->pluck('name')->all());
        $this->assertSame([], Role::query()->where('name', 'guardian')->sole()->permissions()->pluck('name')->all());
    }

    public function test_the_accountant_template_carries_the_finance_permissions(): void
    {
        foreach (['finance.invoices.manage', 'finance.payments.manage', 'finance.refunds.manage', 'finance.accounts.view', 'academic.students.view'] as $name) {
            $this->permission($name);
        }

        $this->seed(DefaultRolesSeeder::class);

        $granted = Role::query()->where('name', 'accountant')->sole()->permissions()->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['finance.invoices.manage', 'finance.payments.manage', 'finance.refunds.manage', 'finance.accounts.view', 'academic.students.view'], $granted);
        $this->assertNotContains('academic.marks.manage', $granted);
    }

    public function test_it_is_idempotent_and_keeps_administrator_changes(): void
    {
        $this->permission('academic.marks.view_own');
        $this->permission('academic.attendance.view_own');
        $this->seed(DefaultRolesSeeder::class);
        $teacher = Role::query()->where('name', 'teacher')->sole();
        $teacher->update(['display_name_ar' => 'معلم معدّل']);
        $teacher->permissions()->detach(Permission::query()->where('name', 'academic.attendance.view_own')->sole());
        $extra = $this->permission('academic.reports.custom');
        $teacher->permissions()->attach($extra);
        $roles = Role::query()->count();

        $this->seed(DefaultRolesSeeder::class);

        $this->assertSame($roles, Role::query()->count());
        $teacher->refresh();
        $this->assertSame('معلم معدّل', $teacher->display_name_ar);
        $granted = $teacher->permissions()->pluck('name')->all();
        $this->assertContains('academic.reports.custom', $granted);
        $this->assertContains('academic.attendance.view_own', $granted);
    }

    public function test_it_never_touches_the_school_administrator_role_and_creates_no_accounts(): void
    {
        $this->permission('academic.marks.view_own');
        $administrator = Role::query()->forceCreate(['name' => Role::ADMINISTRATOR, 'display_name_ar' => 'مدير', 'is_system' => true]);
        $users = User::query()->count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, $administrator->permissions()->count());
        $this->assertSame($users, User::query()->count());
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    private function permission(string $name): Permission
    {
        return Permission::query()->where('name', $name)->first()
            ?? Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']);
    }
}
