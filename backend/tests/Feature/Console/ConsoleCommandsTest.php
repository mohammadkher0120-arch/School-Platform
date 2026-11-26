<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Console\Commands\SchoolTestMigrateCommand;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ConsoleCommandsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_test_migration_refuses_any_database_other_than_the_test_database(): void
    {
        config(['database.connections.pgsql.database' => 'school_platform_dev']);

        $this->artisan('school:test-migrate', ['--fresh' => true, '--force' => true])
            ->expectsOutputToContain('The database must be school_platform_test.')
            ->assertFailed();
    }

    public function test_the_approved_migration_list_matches_the_files_on_disk(): void
    {
        $files = array_map('basename', glob(database_path('migrations').DIRECTORY_SEPARATOR.'*') ?: []);
        sort($files);

        $this->assertSame(SchoolTestMigrateCommand::EXPECTED_MIGRATION_FILES, $files);
    }

    public function test_provisioning_refuses_a_mismatched_database_name_and_an_existing_administrator(): void
    {
        $this->artisan('institute:provision-admin', ['--expected-database' => 'some_other_database'])
            ->expectsOutputToContain('--expected-database')
            ->assertFailed();

        User::factory()->withRole(Role::ADMIN)->create();
        $this->artisan('institute:provision-admin', ['--expected-database' => DB::connection()->getDatabaseName()])
            ->expectsOutputToContain('already exists')
            ->assertFailed();
    }

    public function test_provisioning_creates_the_first_administrator(): void
    {
        $role = Role::query()->where('name', Role::ADMIN)->firstOrFail();
        DB::table('role_user')->where('role_id', $role->id)->delete();

        $this->artisan('institute:provision-admin', ['--expected-database' => DB::connection()->getDatabaseName()])
            ->expectsQuestion('Administrator name', 'First Admin')
            ->expectsQuestion('Administrator email', 'first.admin@institute.test')
            ->expectsQuestion('Password (at least 15 characters)', 'a-very-long-password')
            ->expectsQuestion('Repeat the password', 'a-very-long-password')
            ->expectsConfirmation('Create the administrator first.admin@institute.test in '.DB::connection()->getDatabaseName().'?', 'yes')
            ->assertSuccessful();

        $this->assertTrue(User::query()->where('email', 'first.admin@institute.test')->firstOrFail()->hasRole(Role::ADMIN));
    }
}
