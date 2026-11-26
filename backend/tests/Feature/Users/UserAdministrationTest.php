<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class UserAdministrationTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_the_administrator_creates_lists_and_updates_accounts(): void
    {
        $this->actingAs($this->admin(), 'web');
        $email = 'second.admin.'.random_int(1000, 9999).'@institute.test';

        $id = $this->postJson('/api/admin/users', ['name' => 'Second Admin', 'email' => $email, 'password' => 'admin-password-12', 'roles' => ['institute_admin']])
            ->assertCreated()->assertJsonPath('data.roles', ['institute_admin'])->json('data.id');

        $this->getJson('/api/admin/users?role=institute_admin&search='.urlencode('second admin'))->assertOk()->assertJsonPath('data.0.id', $id);
        $this->patchJson("/api/admin/users/{$id}", ['roles' => ['teacher'], 'name' => 'Renamed'])
            ->assertOk()->assertJsonPath('data.roles', ['teacher'])->assertJsonPath('data.name', 'Renamed');
        $this->postJson('/api/admin/users', ['name' => 'X', 'email' => strtoupper($email), 'password' => 'admin-password-12', 'roles' => ['teacher']])
            ->assertConflict()->assertJsonPath('error_code', 'email_taken');
        $this->postJson('/api/admin/users', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'admin-password-12', 'roles' => ['owner']])
            ->assertUnprocessable()->assertJsonValidationErrors('roles.0');
    }

    public function test_disabling_an_account_ends_its_sessions(): void
    {
        $target = User::factory()->withRole('teacher')->create();
        DB::table('sessions')->insert(['id' => 'target-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin(), 'web')->patchJson("/api/admin/users/{$target->id}", ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
    }

    public function test_an_administrator_cannot_lock_themselves_out(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'web');

        $this->patchJson("/api/admin/users/{$admin->id}", ['is_active' => false])->assertConflict()->assertJsonPath('error_code', 'account_protected');
        $this->patchJson("/api/admin/users/{$admin->id}", ['roles' => ['teacher']])->assertConflict()->assertJsonPath('error_code', 'account_protected');
        $this->assertTrue($admin->refresh()->is_active);
    }

    public function test_roles_are_listed_with_their_permissions(): void
    {
        $roles = $this->actingAs($this->admin(), 'web')->getJson('/api/admin/roles')->assertOk()->json('data');

        $this->assertSame(['institute_admin', 'student', 'teacher'], array_column($roles, 'name'));
        $this->assertContains('homework.submit', $roles[1]['permissions']);
    }

    public function test_only_user_managers_reach_the_administration_endpoints(): void
    {
        [$teacher] = $this->teacherAccount();
        [$student] = $this->studentAccount();

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user, 'web')->getJson('/api/admin/users')->assertForbidden();
            $this->actingAs($user, 'web')->getJson('/api/admin/roles')->assertForbidden();
            $this->actingAs($user, 'web')->patchJson("/api/admin/users/{$user->id}", ['roles' => ['institute_admin']])->assertForbidden();
        }
    }
}
