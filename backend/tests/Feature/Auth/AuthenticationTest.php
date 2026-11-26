<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class AuthenticationTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    private const PASSWORD = 'password-for-tests';

    public function test_login_returns_the_account_with_roles_permissions_and_linked_profiles(): void
    {
        [$user, $teacher] = $this->teacherAccount();

        $response = $this->postJson('/api/auth/login', ['email' => Str::upper($user->email), 'password' => self::PASSWORD])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $response->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.roles', ['teacher'])
            ->assertJsonPath('data.teacher_id', $teacher->id)
            ->assertJsonPath('data.student_id', null);
        $this->assertSame(config('institute_rbac.roles.teacher.permissions'), array_values(array_intersect(
            config('institute_rbac.roles.teacher.permissions'),
            $response->json('data.permissions'),
        )));
        $this->assertCount(count(config('institute_rbac.roles.teacher.permissions')), $response->json('data.permissions'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_wrong_password_and_unknown_email_answer_identically(): void
    {
        $user = User::factory()->create();
        $expected = ['message' => 'Invalid email or password.', 'error_code' => 'invalid_credentials'];

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnauthorized()->assertExactJson($expected);
        $this->postJson('/api/auth/login', ['email' => 'nobody-'.Str::random(8).'@example.test', 'password' => self::PASSWORD])
            ->assertUnauthorized()->assertExactJson($expected);
        $this->assertGuest('web');
    }

    public function test_a_disabled_account_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertUnauthorized()->assertJsonPath('error_code', 'invalid_credentials');
    }

    public function test_repeated_failures_are_throttled_with_retry_after(): void
    {
        $user = User::factory()->create();
        RateLimiter::clear('auth:login:'.hash('sha256', Str::lower($user->email).'|127.0.0.1'));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'too_many_attempts')
            ->assertHeader('Retry-After');
    }

    public function test_login_validation_uses_the_error_envelope(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'validation_failed')
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_me_requires_a_session(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized()->assertExactJson([
            'message' => 'Unauthenticated.',
            'error_code' => 'unauthenticated',
        ]);
    }

    public function test_a_session_of_a_disabled_account_is_ended(): void
    {
        $user = $this->admin();
        $user->forceFill(['is_active' => false])->save();

        $this->actingAs($user, 'web')->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_student_me_links_the_student_profile(): void
    {
        [$user, $student] = $this->studentAccount();

        $this->actingAs($user, 'web')->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.roles', ['student'])
            ->assertJsonPath('data.student_id', $student->id)
            ->assertJsonPath('data.teacher_id', null);
    }

    public function test_logout_ends_the_session(): void
    {
        $user = $this->admin();

        $this->actingAs($user, 'web')->postJson('/api/auth/logout')->assertNoContent();
        $this->assertGuest('web');
    }
}
