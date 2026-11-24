<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RoleBasedAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    private const VIEW = 'test.school.view';

    private const EDIT = 'test.school.edit';

    public function test_gate_denies_a_guest(): void
    {
        $role = $this->createRole('test-viewer');
        $role->permissions()->attach($this->createPermission(self::VIEW));
        User::factory()->create()->roles()->attach($role);

        $this->assertTrue(Gate::denies('has-permission', self::VIEW));
    }

    public function test_gate_denies_a_user_without_roles(): void
    {
        $user = User::factory()->create();
        $this->createPermission(self::VIEW);

        $this->assertTrue(Gate::forUser($user)->denies('has-permission', self::VIEW));
    }

    public function test_gate_denies_a_role_without_permissions(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach($this->createRole('test-empty-role'));
        $this->createPermission(self::VIEW);

        $this->assertTrue(Gate::forUser($user)->denies('has-permission', self::VIEW));
    }

    public function test_gate_allows_a_permission_assigned_through_a_role(): void
    {
        $user = User::factory()->create();
        $role = $this->createRole('test-viewer');
        $permission = $this->createPermission(self::VIEW);
        $user->roles()->attach($role);
        $role->permissions()->attach($permission);

        $this->assertTrue(Gate::forUser($user)->allows('has-permission', self::VIEW));
        $this->assertTrue($role->users()->sole()->is($user));
        $this->assertTrue($permission->roles()->sole()->is($role));
    }

    public function test_gate_denies_a_user_with_only_an_unrelated_permission(): void
    {
        $user = User::factory()->create();
        $role = $this->createRole('test-viewer');
        $user->roles()->attach($role);
        $role->permissions()->attach($this->createPermission(self::VIEW));
        $this->createPermission(self::EDIT);

        $this->assertTrue(Gate::forUser($user)->denies('has-permission', self::EDIT));
    }

    public function test_gate_combines_permissions_from_multiple_roles(): void
    {
        $user = User::factory()->create();
        $viewer = $this->createRole('test-viewer');
        $editor = $this->createRole('test-editor');
        $viewer->permissions()->attach($this->createPermission(self::VIEW));
        $editor->permissions()->attach($this->createPermission(self::EDIT));
        $user->roles()->attach([$viewer->id, $editor->id]);

        $gate = Gate::forUser($user);
        $this->assertTrue($gate->allows('has-permission', self::VIEW));
        $this->assertTrue($gate->allows('has-permission', self::EDIT));
    }

    public function test_gate_rechecks_permissions_after_permission_or_role_removal(): void
    {
        $user = User::factory()->create();
        $role = $this->createRole('test-viewer');
        $permission = $this->createPermission(self::VIEW);
        $user->roles()->attach($role);
        $role->permissions()->attach($permission);
        $user->load('roles.permissions');
        $gate = Gate::forUser($user);

        $this->assertTrue($gate->allows('has-permission', self::VIEW));

        $role->permissions()->detach($permission);
        $this->assertTrue($gate->denies('has-permission', self::VIEW));

        $role->permissions()->attach($permission);
        $this->assertTrue($gate->allows('has-permission', self::VIEW));

        $user->roles()->detach($role);
        $this->assertTrue($gate->denies('has-permission', self::VIEW));
    }

    public function test_gate_denies_unknown_missing_or_invalid_permission_arguments(): void
    {
        $user = User::factory()->create();
        $role = $this->createRole('test-viewer');
        $role->permissions()->attach($this->createPermission(self::VIEW));
        $user->roles()->attach($role);
        $gate = Gate::forUser($user);

        $this->assertTrue($gate->denies('has-permission', 'test.unknown'));
        $this->assertTrue($gate->denies('has-permission'));
        $this->assertTrue($gate->denies('has-permission', ''));
        $this->assertTrue($gate->denies('has-permission', 123));
        $this->assertTrue($gate->denies('has-permission', self::VIEW."\0ignored"));
    }

    public function test_school_administrator_role_has_no_implicit_permission(): void
    {
        $user = User::factory()->create();
        $administrator = $this->createRole('school_admin', isSystem: true);
        $user->roles()->attach($administrator);
        $this->createPermission(self::VIEW);
        $administrator->permissions()->attach($this->createPermission(self::EDIT));
        $gate = Gate::forUser($user);

        $this->assertTrue($gate->denies('has-permission', self::VIEW));
        $this->assertTrue($gate->allows('has-permission', self::EDIT));
    }

    public function test_test_route_returns_401_for_a_guest_and_403_without_the_permission(): void
    {
        Route::get('/_test/rbac', static fn () => response()->noContent())
            ->middleware(['web', 'auth:web', "can:has-permission,'".self::VIEW."'"]);

        $this->getJson('/_test/rbac')->assertUnauthorized();

        $user = User::factory()->create();
        $this->actingAs($user, 'web')->getJson('/_test/rbac')->assertForbidden();

        $role = $this->createRole('test-viewer');
        $role->permissions()->attach($this->createPermission(self::VIEW));
        $user->roles()->attach($role);

        $this->getJson('/_test/rbac')->assertNoContent();
    }

    public function test_rbac_keeps_the_existing_authentication_contract(): void
    {
        $password = 'rbac-authentication-test-password';
        $user = User::factory()->create(['password' => $password]);
        $profile = ['data' => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'roles' => [], 'permissions' => [],
            'teacher_id' => null, 'guardian_id' => null, 'student_id' => null, 'staff_id' => null,
        ]];

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password])
            ->assertOk()
            ->assertExactJson($profile);

        $role = $this->createRole('test-viewer');
        $role->permissions()->attach($this->createPermission(self::VIEW));
        $user->roles()->attach($role);
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $session->flush();
        Auth::forgetGuards();

        $this->withCredentials()
            ->withCookie($session->getName(), $sessionId)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson(['data' => [...$profile['data'], 'roles' => ['test-viewer'], 'permissions' => [self::VIEW]]]);

        $this->postJson('/api/auth/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    private function createRole(string $name, bool $isSystem = false): Role
    {
        return Role::query()->forceCreate([
            'name' => $name,
            'display_name_ar' => 'دور اختبار',
            'is_system' => $isSystem,
        ]);
    }

    private function createPermission(string $name): Permission
    {
        return Permission::query()->forceCreate([
            'name' => $name,
            'group' => 'test',
            'display_name_ar' => 'صلاحية اختبار',
        ]);
    }
}
