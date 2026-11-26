<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

final class PasswordTest extends TestCase
{
    use DatabaseTransactions;

    public function test_changing_the_password_requires_the_current_one_and_keeps_only_this_session(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'other-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user, 'web')->patchJson('/api/auth/password', ['current_password' => 'wrong', 'password' => 'a-brand-new-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->actingAs($user, 'web')->patchJson('/api/auth/password', ['current_password' => 'password-for-tests', 'password' => 'a-brand-new-password'])
            ->assertNoContent();

        $this->assertTrue(Hash::check('a-brand-new-password', $user->refresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
    }

    public function test_forgot_password_answers_the_same_for_known_and_unknown_addresses(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertStatus(202);
        $this->postJson('/api/auth/forgot-password', ['email' => 'unknown@example.test'])->assertStatus(202);

        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_reset_password_with_a_valid_token_and_rejects_an_invalid_one(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/auth/reset-password', ['email' => $user->email, 'token' => 'invalid', 'password' => 'another-long-password'])
            ->assertConflict()->assertJsonPath('error_code', 'reset_token_invalid');

        $token = Password::createToken($user);
        $this->postJson('/api/auth/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'another-long-password'])
            ->assertOk();
        $this->assertTrue(Hash::check('another-long-password', $user->refresh()->password));
    }
}
