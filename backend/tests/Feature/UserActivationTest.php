<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UserActivationTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'password';

    public function test_a_disabled_account_cannot_log_in_and_gets_the_generic_response(): void
    {
        $user = User::factory()->create();
        User::query()->whereKey($user->id)->update(['is_active' => false]);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Invalid email or password.']);

        $this->assertGuest('web');
    }

    public function test_an_active_account_still_logs_in(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_an_existing_session_is_ended_once_the_account_is_disabled(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $this->getJson('/api/auth/me')->assertOk();

        User::query()->whereKey($user->id)->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($user->id), 'web');

        $this->getJson('/api/auth/me')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
        $this->getJson('/api/academic/years')->assertUnauthorized();
    }

    public function test_new_accounts_are_active_by_default(): void
    {
        $this->assertTrue(User::factory()->create()->refresh()->is_active);
    }
}
