<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'school-platform-auth-test-password';

    public function test_valid_login_rotates_the_session_and_returns_only_safe_fields(): void
    {
        $user = $this->createUser();
        $session = $this->app['session.store'];
        $this->withSession(['_token' => Str::random(40)]);
        $oldId = $session->getId();
        $oldToken = $session->token();
        $session->save();

        $this->withCredentials()
            ->withCookie($session->getName(), $oldId)
            ->postJson('/api/auth/login', $this->credentials($user))
            ->assertOk()
            ->assertExactJson([
                'data' => $this->unlinkedPayload($user),
            ])
            ->assertHeaderContains('Cache-Control', 'no-store');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotSame($oldId, $session->getId());
        $this->assertNotSame($oldToken, $session->token());
        $this->assertSame('', $session->getHandler()->read($oldId));
    }

    public function test_wrong_password_and_unknown_email_have_the_same_response(): void
    {
        $user = $this->createUser();
        $error = ['message' => 'Invalid email or password.'];

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnauthorized()
            ->assertExactJson($error);

        $this->postJson('/api/auth/login', [
            'email' => 'missing-'.Str::uuid().'@example.test',
            'password' => self::PASSWORD,
        ])->assertUnauthorized()->assertExactJson($error);

        $this->assertGuest('web');
    }

    public function test_login_requires_an_email_and_password_without_an_accept_header(): void
    {
        $this->post('/api/auth/login')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_rejects_an_invalid_email(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'invalid-email', 'password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_a_username_does_not_substitute_for_the_email(): void
    {
        $this->postJson('/api/auth/login', ['username' => 'someone@example.test', 'password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_current_user_requires_a_session_without_redirecting_to_html(): void
    {
        $this->get('/api/auth/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_current_user_returns_only_safe_fields_from_the_session(): void
    {
        $user = $this->createUser();
        $this->postJson('/api/auth/login', $this->credentials($user))->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();

        $session->flush();
        Auth::forgetGuards();

        $this->withCredentials()
            ->withCookie($session->getName(), $sessionId)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson([
                'data' => $this->unlinkedPayload($user),
            ]);
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/auth/logout')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_logout_invalidates_the_session_and_regenerates_the_csrf_token(): void
    {
        $user = $this->createUser();
        $this->postJson('/api/auth/login', $this->credentials($user))->assertOk();
        $session = $this->app['session.store'];
        $oldId = $session->getId();
        $oldToken = $session->token();
        $session->put('private_session_data', 'present-before-logout');
        $session->save();

        $session->flush();
        Auth::forgetGuards();

        $this->withCredentials()
            ->withCookie($session->getName(), $oldId)
            ->postJson('/api/auth/logout')
            ->assertNoContent()
            ->assertSessionMissing('private_session_data');

        $this->assertGuest('web');
        $this->assertNotSame($oldId, $session->getId());
        $this->assertNotSame($oldToken, $session->token());
        $this->assertSame('', $session->getHandler()->read($oldId));

        $session->flush();
        Auth::forgetGuards();

        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_login_matches_the_stored_email_without_regard_to_letter_case(): void
    {
        $user = User::query()->create([
            'name' => 'Mixed case user',
            'email' => 'Mixed.Case-'.Str::uuid().'@Example.test',
            'password' => self::PASSWORD,
        ]);

        foreach ([Str::lower($user->email), Str::upper($user->email), $user->email] as $email) {
            $this->postJson('/api/auth/login', ['email' => $email, 'password' => self::PASSWORD])
                ->assertOk()
                ->assertJsonPath('data.id', $user->id)
                ->assertJsonPath('data.email', $user->email);

            $this->app['auth']->guard('web')->logout();
        }
    }

    public function test_a_case_variant_of_an_email_still_needs_the_correct_password(): void
    {
        $user = $this->createUser();

        $this->postJson('/api/auth/login', ['email' => Str::upper($user->email), 'password' => 'wrong-password'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Invalid email or password.']);

        $this->assertGuest('web');
    }

    public function test_login_is_throttled_after_five_failures_regardless_of_email_casing(): void
    {
        $user = $this->createUser();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => Str::upper($user->email),
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', $this->credentials($user))
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertExactJson(['message' => 'Too many login attempts.']);

        $this->assertGuest('web');
    }

    public function test_login_and_logout_require_csrf_protection(): void
    {
        $this->app->instance(
            PreventRequestForgery::class,
            new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
            {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            },
        );

        $user = $this->createUser();

        $this->postJson('/api/auth/login', $this->credentials($user))
            ->assertStatus(419)
            ->assertJsonPath('message', 'CSRF token mismatch.');
        $this->postJson('/api/auth/logout')
            ->assertStatus(419)
            ->assertJsonPath('message', 'CSRF token mismatch.');

        $session = $this->app['session.store'];
        $token = Str::random(40);
        $this->withSession(['_token' => $token]);
        $session->save();

        $this->withCredentials()
            ->withCookie($session->getName(), $session->getId())
            ->postJson('/api/auth/login', $this->credentials($user), ['X-CSRF-TOKEN' => $token])
            ->assertOk();
    }

    public function test_me_lists_the_roles_and_effective_permissions_of_a_scoped_role(): void
    {
        $user = $this->createUser();
        $this->roleFromTemplate('teacher', $user);
        $this->roleFromTemplate('accountant', $user);
        $expected = array_values(array_unique([...config('school_roles.teacher.permissions'), ...config('school_roles.accountant.permissions')]));
        sort($expected, SORT_STRING);

        $this->actingAs($user, 'web')->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('data.roles', ['accountant', 'teacher'])->assertJsonPath('data.permissions', $expected);

        $teacherOnly = $this->createUser();
        $this->roleFromTemplate('teacher', $teacherOnly);
        $response = $this->actingAs($teacherOnly, 'web')->getJson('/api/auth/me')->assertOk();
        $this->assertContains('academic.marks.manage_own', $response->json('data.permissions'));
        $this->assertNotContains('finance.invoices.manage', $response->json('data.permissions'));
    }

    public function test_me_matches_the_backend_gate_for_every_permission(): void
    {
        $user = $this->createUser();
        $this->roleFromTemplate('registrar', $user);
        foreach (['academic.students.view', 'finance.fees.view', 'reports.academic.export'] as $name) {
            $this->permission($name);
        }
        $granted = $this->actingAs($user, 'web')->getJson('/api/auth/me')->json('data.permissions');

        foreach (Permission::query()->pluck('name') as $name) {
            $this->assertSame($user->hasPermission($name), in_array($name, $granted, true), $name);
        }
    }

    public function test_school_admin_receives_every_permission_it_holds(): void
    {
        $admin = $this->createUser();
        foreach (['school.profile.view', 'finance.fees.manage', 'admin.audit_logs.view'] as $name) {
            $this->permission($name);
        }
        $role = Role::query()->forceCreate(['name' => Role::ADMINISTRATOR, 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]);
        $role->permissions()->sync(Permission::query()->pluck('id'));
        $admin->roles()->attach($role);

        $data = $this->actingAs($admin, 'web')->getJson('/api/auth/me')->assertOk()->json('data');

        $this->assertSame(['school_admin'], $data['roles']);
        $everything = Permission::query()->orderBy('name')->pluck('name')->all();
        sort($everything, SORT_STRING);
        $this->assertSame($everything, $data['permissions']);
        $this->assertContains('admin.audit_logs.view', $data['permissions']);
    }

    public function test_me_includes_the_linked_profile_ids_and_ignores_archived_ones(): void
    {
        $user = $this->createUser();
        $teacher = DB::table('teachers')->insertGetId(['user_id' => $user->id, 'employee_number' => 'T-ME', 'name_ar' => 'معلم']);
        $guardian = DB::table('guardians')->insertGetId(['user_id' => $user->id, 'name_ar' => 'ولي أمر']);
        $student = DB::table('students')->insertGetId(['user_id' => $user->id, 'student_number' => 'S-ME', 'name_ar' => 'طالب']);
        $staff = DB::table('staff_members')->insertGetId(['user_id' => $user->id, 'employee_number' => 'E-ME', 'name_ar' => 'موظف']);

        $this->actingAs($user, 'web')->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.teacher_id', $teacher)
            ->assertJsonPath('data.guardian_id', $guardian)->assertJsonPath('data.student_id', $student)->assertJsonPath('data.staff_id', $staff);

        DB::table('students')->where('id', $student)->update(['deleted_at' => now()]);
        DB::table('teachers')->where('id', $teacher)->update(['deleted_at' => now()]);
        $this->actingAs($user, 'web')->getJson('/api/auth/me')->assertJsonPath('data.student_id', null)->assertJsonPath('data.teacher_id', null)
            ->assertJsonPath('data.guardian_id', $guardian);
    }

    public function test_login_returns_the_same_payload_as_me(): void
    {
        $user = $this->createUser();
        $this->roleFromTemplate('accountant', $user);

        $login = $this->postJson('/api/auth/login', $this->credentials($user))->assertOk()->json('data');

        $this->assertSame($login, $this->getJson('/api/auth/me')->json('data'));
        $this->assertSame(['accountant'], $login['roles']);
    }

    /**
     * @return array<string, mixed>
     */
    private function unlinkedPayload(User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'roles' => [], 'permissions' => [],
            'teacher_id' => null, 'guardian_id' => null, 'student_id' => null, 'staff_id' => null,
        ];
    }

    private function permission(string $name): Permission
    {
        return Permission::query()->where('name', $name)->first()
            ?? Permission::query()->forceCreate(['name' => $name, 'group' => explode('.', $name)[0], 'display_name_ar' => 'صلاحية']);
    }

    private function roleFromTemplate(string $name, User $user): void
    {
        $role = Role::query()->where('name', $name)->first() ?? Role::query()->forceCreate(['name' => $name, 'display_name_ar' => $name]);
        foreach (config("school_roles.$name.permissions") as $permission) {
            $role->permissions()->syncWithoutDetaching([
                $this->permission($permission)->getKey(),
            ]);
        }
        $user->roles()->syncWithoutDetaching([$role->getKey()]);
    }

    private function createUser(): User
    {
        return User::query()->create([
            'name' => 'Authentication test user',
            'email' => 'auth-'.Str::uuid().'@example.test',
            'password' => self::PASSWORD,
        ]);
    }

    private function credentials(User $user): array
    {
        return ['email' => $user->email, 'password' => self::PASSWORD];
    }
}
