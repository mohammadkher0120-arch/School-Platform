<?php

declare(strict_types=1);

namespace Tests\Feature\Deployment;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

/**
 * What a hosted deployment (Render with Neon and an S3-compatible bucket) relies on.
 */
final class ProductionReadinessTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_the_health_check_answers_200_without_a_session(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_a_database_url_carries_host_credentials_and_sslmode_into_the_connection(): void
    {
        $config = [
            'driver' => 'pgsql',
            'url' => 'postgresql://owner:p%40ss@ep-cool-123.eu-central-1.aws.neon.tech/institute?sslmode=require&channel_binding=require',
            'host' => '127.0.0.1', 'port' => '5432', 'database' => 'x', 'username' => 'x', 'password' => '', 'sslmode' => 'prefer',
        ];

        $parsed = (new ConfigurationUrlParser)->parseConfiguration($config);

        $this->assertSame('ep-cool-123.eu-central-1.aws.neon.tech', $parsed['host']);
        $this->assertSame('institute', $parsed['database']);
        $this->assertSame('owner', $parsed['username']);
        $this->assertSame('p@ss', $parsed['password']);
        $this->assertSame('require', $parsed['sslmode'], 'The sslmode of the URL wins over the DB_SSLMODE default.');

        $connector = (new ConnectionFactory($this->app))->createConnector($parsed);
        $dsn = (string) (new ReflectionMethod($connector, 'getDsn'))->invoke($connector, $parsed);
        $this->assertStringContainsString('sslmode=require', $dsn);
        $this->assertStringContainsString('ep-cool-123.eu-central-1.aws.neon.tech', $dsn);
    }

    public function test_the_logo_of_a_private_bucket_is_served_through_the_application(): void
    {
        // A disk that is not a local one stands for the bucket: the logo then goes through the application.
        $root = storage_path('framework/testing/bucket');
        Storage::extend('bucket-like', fn ($app, array $config) => Storage::createLocalDriver($config));
        config([
            'filesystems.disks.bucket' => ['driver' => 'bucket-like', 'root' => $root],
            'institute.uploads.public_disk' => 'bucket',
        ]);
        Storage::disk('bucket')->put('institute/logo.png', UploadedFile::fake()->image('logo.png', 40, 40)->getContent());
        DB::table('institute_profile')->updateOrInsert(['id' => 1], ['name' => 'Institute', 'currency_code' => 'JOD', 'logo_path' => 'institute/logo.png', 'created_at' => now(), 'updated_at' => now()]);

        $url = $this->actingAs($this->admin(), 'web')->getJson('/api/settings/profile')->assertOk()->json('data.logo_url');

        $this->assertStringContainsString('/api/settings/profile/logo?v=', $url);
        try {
            $this->get('/api/settings/profile/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        } finally {
            Storage::disk('bucket')->deleteDirectory('institute');
        }
    }

    public function test_without_a_logo_the_logo_endpoint_answers_204_and_needs_a_session(): void
    {
        DB::table('institute_profile')->updateOrInsert(['id' => 1], ['name' => 'Institute', 'currency_code' => 'JOD', 'logo_path' => null, 'created_at' => now(), 'updated_at' => now()]);

        $this->getJson('/api/settings/profile/logo')->assertUnauthorized();
        $this->actingAs($this->admin(), 'web')->get('/api/settings/profile/logo')->assertNoContent();
    }

    public function test_unknown_api_addresses_stay_json_404_and_pages_open_the_built_app(): void
    {
        $this->getJson('/api/nothing-here')->assertNotFound()->assertJsonPath('error_code', 'not_found');

        $app = public_path('spa.html');
        $existed = is_file($app);
        if (! $existed) {
            file_put_contents($app, '<!doctype html><title>app</title>');
        }
        try {
            $this->get('/groups/1')->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
            $this->get('/storage/missing.png')->assertNotFound();
        } finally {
            if (! $existed) {
                unlink($app);
            }
        }
        $this->get('/groups/1')->assertNotFound();
    }

    public function test_the_first_administrator_is_created_once_from_the_environment(): void
    {
        Role::query()->where('name', Role::ADMIN)->firstOrFail()->users()->detach();

        $this->environment(['INSTITUTE_ADMIN_NAME' => 'Hosted Admin', 'INSTITUTE_ADMIN_EMAIL' => 'hosted.admin@example.test', 'INSTITUTE_ADMIN_PASSWORD' => 'short']);
        $this->artisan('institute:provision-admin-from-env')->assertFailed();
        $this->assertFalse(User::query()->where('email', 'hosted.admin@example.test')->exists());

        $this->environment(['INSTITUTE_ADMIN_PASSWORD' => 'a-long-hosted-password-1']);
        $this->artisan('institute:provision-admin-from-env')->assertSuccessful();
        $this->assertTrue(User::query()->where('email', 'hosted.admin@example.test')->first()?->roles()->where('name', Role::ADMIN)->exists());

        // A restart changes nothing.
        $this->artisan('institute:provision-admin-from-env')->expectsOutputToContain('already exists')->assertSuccessful();
        $this->assertSame(1, User::query()->where('email', 'hosted.admin@example.test')->count());

        $this->environment(['INSTITUTE_ADMIN_NAME' => '', 'INSTITUTE_ADMIN_EMAIL' => '', 'INSTITUTE_ADMIN_PASSWORD' => '']);
        $this->artisan('institute:provision-admin-from-env')->expectsOutputToContain('nothing to provision')->assertSuccessful();
    }

    /**
     * @param  array<string, string>  $values
     */
    private function environment(array $values): void
    {
        foreach ($values as $name => $value) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }

    protected function tearDown(): void
    {
        foreach (['INSTITUTE_ADMIN_NAME', 'INSTITUTE_ADMIN_EMAIL', 'INSTITUTE_ADMIN_PASSWORD'] as $name) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }
        parent::tearDown();
    }
}
