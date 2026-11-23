<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserRoleAdministrationTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'a-long-test-password';

    public function test_every_administration_route_requires_a_session_and_the_matching_permission(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();
        $this->getJson('/api/admin/roles')->assertUnauthorized();
        $this->getJson('/api/admin/permissions')->assertUnauthorized();

        $this->actingAs($this->userWith('admin.users.view', 'admin.roles.view'), 'web');
        $this->getJson('/api/admin/users')->assertOk();
        $this->getJson('/api/admin/roles')->assertOk();
        $this->getJson('/api/admin/permissions')->assertOk();
        $this->postJson('/api/admin/users', $this->newUser())->assertForbidden();
        $this->postJson('/api/admin/roles', $this->newRole())->assertForbidden();
        $this->deleteJson('/api/admin/roles/1')->assertForbidden();
        $this->putJson('/api/admin/users/1/roles', ['roles' => []])->assertForbidden();

        $this->actingAs($this->userWith('admin.users.manage', 'admin.roles.manage'), 'web');
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/roles')->assertForbidden();
    }

    public function test_roles_are_created_updated_and_deleted_with_their_permissions(): void
    {
        $this->actingAs($this->userWith('admin.roles.view', 'admin.roles.manage'), 'web');
        $this->permission('academic.marks.view_own');
        $this->permission('academic.marks.manage_own');

        $created = $this->postJson('/api/admin/roles', $this->newRole())->assertCreated()
            ->assertJsonPath('data.name', 'new_teacher')->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.permissions', ['academic.marks.view_own']);
        $id = $created->json('data.id');

        $this->patchJson("/api/admin/roles/$id", ['display_name_ar' => 'معلم محدّث', 'permissions' => ['academic.marks.view_own', 'academic.marks.manage_own']])
            ->assertOk()->assertJsonPath('data.display_name_ar', 'معلم محدّث')
            ->assertJsonPath('data.permissions', ['academic.marks.manage_own', 'academic.marks.view_own']);
        $this->patchJson("/api/admin/roles/$id", ['permissions' => []])->assertOk()->assertJsonPath('data.permissions', []);
        $this->getJson("/api/admin/roles/$id")->assertOk()->assertJsonPath('data.name', 'new_teacher');

        $member = User::factory()->create();
        $member->roles()->attach($id);
        $this->deleteJson("/api/admin/roles/$id")->assertConflict();
        $member->roles()->detach($id);
        $this->deleteJson("/api/admin/roles/$id")->assertNoContent();
        $this->getJson("/api/admin/roles/$id")->assertNotFound();
    }

    public function test_role_input_is_validated_and_system_roles_are_protected(): void
    {
        $this->actingAs($this->userWith('admin.roles.view', 'admin.roles.manage'), 'web');
        $system = Role::query()->forceCreate(['name' => Role::ADMINISTRATOR, 'display_name_ar' => 'مدير', 'is_system' => true]);
        $this->postJson('/api/admin/roles', $this->newRole())->assertUnprocessable()->assertJsonValidationErrors('permissions.0');

        $this->permission('academic.marks.view_own');
        $this->postJson('/api/admin/roles', $this->newRole(['name' => Role::ADMINISTRATOR]))->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/admin/roles', $this->newRole(['name' => 'Bad Name']))->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/admin/roles', $this->newRole(['unknown' => true]))->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson('/api/admin/roles', $this->newRole(['permissions' => ['academic.marks.view_own', 'academic.marks.view_own']]))
            ->assertUnprocessable();
        $this->post('/api/admin/roles', $this->newRole())->assertStatus(415);
        $this->postJson('/api/admin/roles', $this->newRole())->assertCreated();
        $this->postJson('/api/admin/roles', $this->newRole())->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->patchJson("/api/admin/roles/{$system->id}", ['display_name_ar' => 'x'])->assertConflict();
        $this->deleteJson("/api/admin/roles/{$system->id}")->assertConflict();
        $this->getJson('/api/admin/roles/999999')->assertNotFound();
    }

    public function test_users_are_created_with_roles_and_can_log_in(): void
    {
        $this->actingAs($this->userWith('admin.users.view', 'admin.users.manage'), 'web');
        $role = Role::query()->forceCreate(['name' => 'registrar', 'display_name_ar' => 'مسجل']);

        $response = $this->postJson('/api/admin/users', $this->newUser(['roles' => ['registrar']]))->assertCreated()
            ->assertJsonPath('data.email', 'teacher@example.test')->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.roles', ['registrar'])->assertJsonMissingPath('data.password');
        $id = $response->json('data.id');
        $this->assertTrue(Hash::check(self::PASSWORD, User::query()->findOrFail($id)->password));
        $this->assertTrue($role->users()->whereKey($id)->exists());

        $this->postJson('/api/admin/users', $this->newUser(['email' => 'TEACHER@example.test']))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/admin/users', $this->newUser(['email' => 'short@example.test', 'password' => 'short']))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/admin/users', $this->newUser(['email' => 'x@example.test', 'roles' => ['missing']]))->assertUnprocessable();
        $this->getJson("/api/admin/users/$id")->assertOk()->assertJsonPath('data.name', 'New Teacher');
        $this->getJson('/api/admin/users/999999')->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => 'teacher@example.test', 'password' => self::PASSWORD])->assertOk();
    }

    public function test_system_roles_cannot_be_assigned_and_the_school_administrator_is_protected(): void
    {
        $actor = $this->userWith('admin.users.view', 'admin.users.manage');
        $this->actingAs($actor, 'web');
        $system = Role::query()->forceCreate(['name' => Role::ADMINISTRATOR, 'display_name_ar' => 'مدير', 'is_system' => true]);
        $administrator = User::factory()->create();
        $administrator->roles()->attach($system);
        $plain = User::factory()->create();

        $this->postJson('/api/admin/users', $this->newUser(['roles' => [Role::ADMINISTRATOR]]))->assertConflict();
        $this->putJson("/api/admin/users/{$plain->id}/roles", ['roles' => [Role::ADMINISTRATOR]])->assertConflict();
        $this->putJson("/api/admin/users/{$administrator->id}/roles", ['roles' => []])->assertConflict();
        $this->patchJson("/api/admin/users/{$administrator->id}", ['is_active' => false])->assertConflict();
        $this->patchJson("/api/admin/users/{$administrator->id}", ['password' => self::PASSWORD.'-new'])->assertConflict();
        $this->patchJson("/api/admin/users/{$actor->id}", ['is_active' => false])->assertConflict();
        $this->assertTrue($administrator->refresh()->is_active);
    }

    public function test_roles_can_be_replaced_and_disabling_an_account_ends_its_sessions(): void
    {
        $this->actingAs($this->userWith('admin.users.view', 'admin.users.manage'), 'web');
        Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        Role::query()->forceCreate(['name' => 'registrar', 'display_name_ar' => 'مسجل']);
        $user = User::factory()->create();

        $this->putJson("/api/admin/users/{$user->id}/roles", ['roles' => ['teacher', 'registrar']])->assertOk()
            ->assertJsonPath('data.roles', ['registrar', 'teacher']);
        $this->putJson("/api/admin/users/{$user->id}/roles", ['roles' => ['teacher']])->assertOk()->assertJsonPath('data.roles', ['teacher']);

        $this->storeSession($user, 'session-one');
        $this->patchJson("/api/admin/users/{$user->id}", ['name' => 'Renamed', 'email' => 'Renamed@Example.test'])->assertOk()
            ->assertJsonPath('data.name', 'Renamed');
        $this->assertDatabaseHas('sessions', ['id' => 'session-one']);
        $this->patchJson("/api/admin/users/{$user->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseMissing('sessions', ['id' => 'session-one']);

        $this->patchJson("/api/admin/users/{$user->id}", [])->assertUnprocessable();
        $this->patchJson("/api/admin/users/{$user->id}", ['is_active' => 'no'])->assertUnprocessable();
        $other = User::factory()->create();
        $this->patchJson("/api/admin/users/{$other->id}", ['email' => 'RENAMED@example.test'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->patchJson("/api/admin/users/{$other->id}", ['email' => $other->email])->assertOk();
    }

    public function test_user_list_is_paginated_by_key(): void
    {
        $this->actingAs($this->userWith('admin.users.view'), 'web');
        User::factory()->count(52)->create();

        $first = $this->getJson('/api/admin/users')->assertOk()->assertJsonCount(50, 'data');
        $next = $first->json('meta.next_after_id');
        $this->assertIsString($next);
        $this->getJson("/api/admin/users?after_id=$next")->assertOk()->assertJsonPath('meta.next_after_id', null);
        $this->getJson('/api/admin/users?after_id=abc')->assertUnprocessable();
        $this->getJson('/api/admin/users?page=2')->assertUnprocessable();
    }

    public function test_an_authenticated_user_changes_the_own_password_and_other_sessions_end(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->actingAs($user, 'web');
        $this->storeSession($user, 'other-session');

        $this->postJson('/api/auth/password', ['current_password' => 'wrong-password', 'password' => 'brand-new-password'])->assertUnprocessable();
        $this->postJson('/api/auth/password', ['current_password' => self::PASSWORD, 'password' => self::PASSWORD])->assertUnprocessable();
        $this->postJson('/api/auth/password', ['current_password' => self::PASSWORD, 'password' => 'short'])->assertUnprocessable();
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);

        $this->postJson('/api/auth/password', ['current_password' => self::PASSWORD, 'password' => 'brand-new-password'])->assertNoContent();
        $this->assertTrue(Hash::check('brand-new-password', $user->refresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
    }

    public function test_password_reset_links_never_reveal_accounts_and_tokens_work_once(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $disabled = User::factory()->create();
        User::query()->whereKey($disabled->id)->update(['is_active' => false]);
        $this->storeSession($user, 'reset-session');

        foreach ([strtoupper($user->email), 'missing@example.test', $disabled->email] as $email) {
            $this->postJson('/api/auth/forgot-password', ['email' => $email])->assertStatus(202)
                ->assertExactJson(['message' => 'If the address belongs to an active account, a reset link has been sent.']);
        }
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        Notification::assertNotSentTo($disabled, ResetPassword::class);

        $token = Password::broker()->createToken($user);
        $this->postJson('/api/auth/reset-password', ['email' => $user->email, 'token' => 'wrong', 'password' => 'another-long-password'])->assertUnprocessable();
        $this->postJson('/api/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'short'])->assertUnprocessable();
        $this->postJson('/api/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'another-long-password'])
            ->assertOk()->assertJsonPath('message', 'The password has been reset.');
        $this->assertTrue(Hash::check('another-long-password', $user->refresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'reset-session']);
        $this->postJson('/api/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'yet-another-password'])->assertUnprocessable();
    }

    public function test_reset_requests_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.test'])->assertStatus(202);
        }

        $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.test'])->assertStatus(429);
    }

    private function newRole(array $overrides = []): array
    {
        return ['name' => 'new_teacher', 'display_name_ar' => 'معلم', 'display_name_en' => 'Teacher', 'description' => null,
            'permissions' => ['academic.marks.view_own'], ...$overrides];
    }

    private function newUser(array $overrides = []): array
    {
        return ['name' => 'New Teacher', 'email' => 'teacher@example.test', 'password' => self::PASSWORD, ...$overrides];
    }

    private function permission(string $name): Permission
    {
        return Permission::query()->where('name', $name)->first()
            ?? Permission::query()->forceCreate(['name' => $name, 'group' => explode('.', $name)[0], 'display_name_ar' => 'صلاحية اختبار']);
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'admin-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach($this->permission($name));
        }

        return $user;
    }

    private function storeSession(User $user, string $id): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    }
}
