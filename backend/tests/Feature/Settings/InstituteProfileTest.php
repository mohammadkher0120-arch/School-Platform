<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class InstituteProfileTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_every_role_reads_the_profile_and_only_the_administrator_changes_it(): void
    {
        [$teacher] = $this->teacherAccount();
        $payload = ['name' => 'Al Ufuq Institute', 'phone' => '+962 6 555 0000', 'email' => 'info@ufuq.test', 'address' => 'Amman', 'currency_code' => 'JOD'];

        $this->actingAs($teacher, 'web')->getJson('/api/settings/profile')->assertOk()->assertJsonStructure(['data' => ['name', 'currency_code', 'logo_url', 'is_configured']]);
        $this->putJson('/api/settings/profile', $payload)->assertForbidden();

        $this->actingAs($this->admin(), 'web')->putJson('/api/settings/profile', $payload)
            ->assertOk()->assertJsonPath('data.name', 'Al Ufuq Institute')->assertJsonPath('data.is_configured', true);
        $this->putJson('/api/settings/profile', ['name' => 'Missing fields'])->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'email', 'address', 'currency_code']);
        $this->putJson('/api/settings/profile', ['currency_code' => 'usd'] + $payload)->assertUnprocessable()->assertJsonValidationErrors('currency_code');
    }

    public function test_uploading_a_logo_replaces_the_previous_file(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin(), 'web');

        $first = $this->post('/api/settings/profile/logo', ['logo' => UploadedFile::fake()->image('logo.png', 120, 120)], ['Accept' => 'application/json'])
            ->assertOk()->json('data.logo_url');
        $this->post('/api/settings/profile/logo', ['logo' => UploadedFile::fake()->image('logo2.png', 120, 120)], ['Accept' => 'application/json'])->assertOk();

        $this->assertNotNull($first);
        $this->assertCount(1, Storage::disk('public')->allFiles('institute'));
        $this->post('/api/settings/profile/logo', ['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');
    }
}
