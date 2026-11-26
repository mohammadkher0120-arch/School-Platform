<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\Course;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class ErrorEnvelopeTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_unknown_routes_and_wrong_methods_use_the_envelope(): void
    {
        $this->actingAs($this->admin(), 'web');

        $this->getJson('/api/nothing-here')->assertNotFound()->assertExactJson(['message' => 'The requested resource was not found.', 'error_code' => 'not_found']);
        $this->putJson('/api/courses')->assertStatus(405)->assertJsonPath('error_code', 'method_not_allowed');
    }

    public function test_json_writes_require_a_json_body(): void
    {
        $this->actingAs($this->admin(), 'web');

        $this->call('POST', '/api/courses', ['code' => 'X'], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'text/plain'], 'code=X')
            ->assertStatus(415)->assertJsonPath('error_code', 'unsupported_media_type');
        $this->call('POST', '/api/courses', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], '[1,2]')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
    }

    public function test_every_api_response_carries_a_request_id_and_no_store(): void
    {
        $this->actingAs($this->admin(), 'web');

        $response = $this->getJson('/api/courses', ['X-Request-Id' => 'support-trace-0001'])->assertOk();
        $this->assertSame('support-trace-0001', $response->headers->get('X-Request-Id'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $generated = $this->getJson('/api/courses/'.Course::factory()->create()->id, ['X-Request-Id' => 'bad id!'])->headers->get('X-Request-Id');
        $this->assertMatchesRegularExpression('/\A[0-9a-f-]{36}\z/', (string) $generated);
    }

    public function test_the_csrf_cookie_endpoint_answers_without_a_session(): void
    {
        $this->getJson('/api/auth/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');
    }
}
