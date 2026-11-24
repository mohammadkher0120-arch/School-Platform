<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class SpaReadinessTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const ORIGIN = 'http://localhost:5173';

    public function test_a_listed_origin_may_call_the_api_with_credentials(): void
    {
        config(['cors.allowed_origins' => [self::ORIGIN]]);

        $preflight = $this->call('OPTIONS', '/api/dashboard', server: [
            'HTTP_ORIGIN' => self::ORIGIN, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST', 'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-xsrf-token',
        ]);
        $preflight->assertSuccessful()->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)->assertHeader('Access-Control-Allow-Credentials', 'true');
        $this->assertStringContainsString('POST', $preflight->headers->get('Access-Control-Allow-Methods'));
        $this->assertStringContainsStringIgnoringCase('x-xsrf-token', $preflight->headers->get('Access-Control-Allow-Headers'));

        $this->actingAs($this->userWithPermissions(), 'web');
        $this->getJson('/api/dashboard', ['Origin' => self::ORIGIN])->assertOk()->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_an_unlisted_origin_is_never_echoed_back(): void
    {
        config(['cors.allowed_origins' => [self::ORIGIN]]);

        // With a single configured origin the library answers with that origin, which a browser rejects for any other site.
        $preflight = $this->call('OPTIONS', '/api/dashboard', server: ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET']);
        $this->assertNotSame('https://evil.example', $preflight->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $preflight->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('https://evil.example', $this->getJson('/api/dashboard', ['Origin' => 'https://evil.example'])->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_no_origin_is_allowed_unless_configured(): void
    {
        $this->assertSame([], config('cors.allowed_origins'));
        $this->assertTrue(config('cors.supports_credentials'));
        $this->getJson('/api/dashboard', ['Origin' => self::ORIGIN])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_the_csrf_bootstrap_sets_the_xsrf_cookie_that_unlocks_the_first_write(): void
    {
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $user = User::factory()->create(['password' => 'a-long-fixture-password-1']);
        $credentials = ['email' => $user->email, 'password' => 'a-long-fixture-password-1'];

        $this->postJson('/api/auth/login', $credentials)->assertStatus(419)->assertExactJson(['message' => 'CSRF token mismatch.']);

        $bootstrap = $this->get('/api/auth/csrf-cookie')->assertNoContent();
        $xsrf = $bootstrap->getCookie('XSRF-TOKEN', decrypt: false);
        $session = $bootstrap->getCookie(config('session.cookie'), decrypt: false);
        $this->assertNotNull($xsrf);
        $this->assertNotNull($session);
        $this->assertFalse($xsrf->isHttpOnly(), 'The frontend must be able to read the XSRF-TOKEN cookie.');
        $this->assertTrue($session->isHttpOnly(), 'The session cookie must stay hidden from scripts.');

        $this->withCredentials()->withUnencryptedCookie(config('session.cookie'), $session->getValue())->postJson('/api/auth/login', $credentials, ['X-XSRF-TOKEN' => urldecode($xsrf->getValue())]);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_every_api_failure_answers_with_a_message_envelope(): void
    {
        $this->app['config']->set('app.debug', true);
        Route::middleware('web')->group(function (): void {
            Route::get('/api/_envelope/boom', fn () => throw new RuntimeException('secret detail that must not reach the client'));
            Route::get('/api/_envelope/teapot', fn () => abort(418));
        });
        $this->actingAs($this->userWithPermissions(), 'web');

        $cases = [
            ['GET', '/api/does-not-exist', 404, 'Not Found'],
            ['POST', '/api/dashboard', 405, 'Method Not Allowed'],
            ['GET', '/api/admin/audit-logs', 403, 'This action is unauthorized.'],
            ['GET', '/api/_envelope/teapot', 418, "I'm a teapot"],
            ['GET', '/api/_envelope/boom', 500, 'The service is temporarily unavailable.'],
            ['GET', '/api/academic/years/not-a-number', 404, null],
        ];
        foreach ($cases as [$method, $uri, $status, $message]) {
            $response = $this->json($method, $uri)->assertStatus($status);
            $body = $response->json();
            $this->assertIsArray($body, "$method $uri");
            $this->assertIsString($body['message'], "$method $uri");
            $this->assertArrayNotHasKey('exception', $body);
            $this->assertArrayNotHasKey('trace', $body);
            $this->assertStringNotContainsString('secret detail', $response->getContent());
            if ($message !== null) {
                $this->assertSame($message, $body['message'], "$method $uri");
            }
        }
        $this->json('POST', '/api/dashboard')->assertHeader('Allow');

        $this->postJson('/api/communications/announcements', [])->assertForbidden();
        $this->actingAs($this->userWithPermissions('communications.announcements.manage'), 'web');
        $this->postJson('/api/communications/announcements', [])->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['payload']]);
    }

    public function test_guests_and_throttled_clients_get_the_same_envelope(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

        $key = 'auth:login:'.hash('sha256', 'someone@example.test|127.0.0.1');
        RateLimiter::clear($key);
        foreach (range(1, 5) as $ignored) {
            $this->postJson('/api/auth/login', ['email' => 'someone@example.test', 'password' => 'wrong-password-1'])->assertUnauthorized();
        }
        $this->postJson('/api/auth/login', ['email' => 'someone@example.test', 'password' => 'wrong-password-1'])->assertTooManyRequests()
            ->assertHeader('Retry-After')->assertExactJson(['message' => 'Too many login attempts.']);
        RateLimiter::clear($key);
    }
}
