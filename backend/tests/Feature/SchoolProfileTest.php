<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Tests\Support\DatabaseSafetyGuard;
use Tests\TestCase;

class SchoolProfileTest extends TestCase
{
    use DatabaseTransactions;

    private const URI = '/api/school/profile';

    private const VIEW = 'school.profile.view';

    private const UPDATE = 'school.profile.update';

    private const PASSWORD = 'school-profile-test-password';

    public function test_guest_requests_return_json_unauthorized_with_csrf_enabled(): void
    {
        $this->enforceCsrf();

        $this->get(self::URI)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->put(self::URI, ['name' => 'Rejected'])->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->assertDatabaseCount('school_profile', 0);
    }

    public function test_school_admin_without_permissions_cannot_view_or_write_the_profile(): void
    {
        $this->enforceCsrf();
        $user = $this->createUser();
        $role = Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة']);
        $user->roles()->attach($role);

        $this->actingAs($user, 'web')->get(self::URI)->assertForbidden()->assertJsonStructure(['message']);
        $this->put(self::URI, ['name' => 'Rejected'])->assertForbidden()->assertJsonStructure(['message']);
        $this->assertDatabaseCount('school_profile', 0);
    }

    public function test_authorized_get_returns_null_without_initializing_the_profile(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web')
            ->get(self::URI)
            ->assertOk()
            ->assertExactJson(['data' => null])
            ->assertHeaderContains('Cache-Control', 'no-store');

        $this->assertDatabaseCount('school_profile', 0);
    }

    public function test_first_put_creates_the_singleton_and_get_exposes_only_profile_fields(): void
    {
        $profile = [
            'name' => 'Al Noor School',
            'legal_name' => 'Al Noor Private School',
            'email' => 'office@example.test',
            'phone' => '+971 555 0100',
            'website' => 'https://school.example.test',
            'address' => '10 School Road',
            'city' => 'Dubai',
            'state_province' => 'Dubai',
            'country_code' => 'AE',
            'postal_code' => '12345',
        ];

        $stored = [
            ...$profile, 'code' => null, 'establishment_year' => null, 'timezone' => 'UTC', 'currency_code' => null,
            'locale' => 'ar', 'tax_number' => null, 'license_number' => null, 'is_active' => true, 'logo_url' => null,
        ];

        $this->actingAs($this->userWithPermissions(self::VIEW, self::UPDATE), 'web')
            ->putJson(self::URI, $profile)
            ->assertCreated()
            ->assertExactJson(['data' => $stored]);

        $this->get(self::URI)->assertOk()->assertExactJson(['data' => $stored]);
        $this->assertDatabaseCount('school_profile', 1);
        $this->assertDatabaseHas('school_profile', ['id' => 1, ...$profile, 'timezone' => 'UTC', 'locale' => 'ar', 'is_active' => true]);
    }

    public function test_update_preserves_omitted_fields_and_can_clear_nullable_values(): void
    {
        DB::table('school_profile')->insert([
            'id' => 1, 'name' => 'Existing school', 'email' => 'office@example.test',
            'phone' => '+971 555 0100', 'code' => 'existing-school', 'logo_path' => 'private/logo.png',
        ]);
        $original = DB::table('school_profile')->first();

        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web')
            ->putJson(self::URI, ['phone' => null, 'city' => 'Dubai'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Existing school')
            ->assertJsonPath('data.email', 'office@example.test')
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.city', 'Dubai')
            ->assertJsonPath('data.code', 'existing-school')
            ->assertJsonMissingPath('data.logo_path');

        $this->assertDatabaseCount('school_profile', 1);
        $this->assertDatabaseHas('school_profile', [
            'id' => 1, 'phone' => null, 'city' => 'Dubai', 'code' => 'existing-school',
            'logo_path' => 'private/logo.png', 'created_at' => $original->created_at,
        ]);
    }

    public function test_repeating_the_same_put_keeps_one_row_and_preserves_its_timestamps(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $payload = ['name' => 'One school', 'city' => 'Dubai'];

        $created = $this->putJson(self::URI, $payload)->assertCreated();
        DB::table('school_profile')->where('id', 1)->update(['updated_at' => '2026-01-01 00:00:00+00']);
        $original = DB::table('school_profile')->first();

        $this->putJson(self::URI, $payload)->assertOk()->assertExactJson($created->json());
        $this->assertDatabaseCount('school_profile', 1);
        $this->assertEquals($original, DB::table('school_profile')->first());
    }

    public function test_initialization_requires_a_name_and_a_supplied_name_cannot_be_null(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');

        $this->put(self::URI, ['city' => 'Dubai'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->putJson(self::URI, ['name' => null])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('school_profile', 0);
    }

    public function test_invalid_profile_values_are_rejected_before_any_write(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web')
            ->putJson(self::URI, [
                'name' => str_repeat('x', 201),
                'legal_name' => ['unexpected array'],
                'email' => 'bad-email',
                'phone' => 12345,
                'website' => 'javascript:alert(1)',
                'address' => "bad\0address",
                'country_code' => 'ARE',
                'postal_code' => str_repeat('x', 21),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'legal_name', 'email', 'phone', 'website', 'address', 'country_code', 'postal_code']);

        $this->assertDatabaseCount('school_profile', 0);
    }

    public function test_malformed_json_and_non_object_json_are_rejected(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $headers = ['CONTENT_TYPE' => 'application/json'];

        $this->call('PUT', self::URI, [], [], [], $headers, '{"name":')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->call('PUT', self::URI, [], [], [], $headers, '[]')
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertDatabaseCount('school_profile', 0);
    }

    public function test_system_fields_and_unrecognized_attributes_cannot_be_mass_assigned(): void
    {
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'Original school']);
        $original = DB::table('school_profile')->first();
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');

        foreach ([
            'id' => 2, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01',
            'logo_path' => 'private.png', 'tenant_id' => 2, 'role_id' => 1,
            'permissions' => [self::VIEW], 'unknown' => true,
        ] as $field => $value) {
            $this->putJson(self::URI, ['name' => 'Forged', $field => $value])
                ->assertUnprocessable()->assertJsonValidationErrors('payload');
        }

        $this->putJson(self::URI.'?name=Forged', ['city' => 'Dubai'])
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->assertDatabaseCount('school_profile', 1);
        $this->assertEquals($original, DB::table('school_profile')->first());
    }

    public function test_view_and_update_permissions_are_independent(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $this->getJson(self::URI)->assertForbidden();
        $this->putJson(self::URI, ['name' => 'School'])->assertCreated();

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson(self::URI)->assertOk()->assertJsonPath('data.name', 'School');
        $this->putJson(self::URI, ['name' => 'Rejected'])->assertForbidden();
        $this->assertDatabaseHas('school_profile', ['id' => 1, 'name' => 'School']);
    }

    public function test_existing_email_login_session_and_csrf_token_protect_profile_writes(): void
    {
        $user = $this->userWithPermissions(self::UPDATE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();

        $this->withCredentials()->withCookie($session->getName(), $sessionId);
        $this->putJson(self::URI, ['name' => 'Rejected'])
            ->assertStatus(419)->assertJsonPath('message', 'CSRF token mismatch.');
        $this->assertDatabaseCount('school_profile', 0);

        $session->flush();
        Auth::forgetGuards();
        $this->putJson(self::URI, ['name' => 'School'], ['X-CSRF-TOKEN' => $token])->assertCreated();

        $session->flush();
        Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.email', $user->email);
    }

    public function test_profile_writes_leave_settings_and_rbac_assignments_unchanged(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        DB::table('school_settings')->insert(['key' => 'test.profile.unrelated', 'value' => '"retained"']);
        $tables = ['school_settings', 'roles', 'permissions', 'role_user', 'permission_role'];
        $baseline = [];
        foreach ($tables as $table) {
            $baseline[$table] = DB::table($table)->get()->all();
        }

        $this->putJson(self::URI, ['name' => 'School'])->assertCreated();
        $this->putJson(self::URI, ['city' => 'Dubai'])->assertOk();

        foreach ($tables as $table) {
            $this->assertEqualsCanonicalizing($baseline[$table], DB::table($table)->get()->all());
        }
    }

    public function test_insert_conflict_updates_the_winning_row_without_creating_a_duplicate(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $insertedWinner = false;

        // Simulate the winning insert after the initial lookup, inside the fixture transaction.
        DB::connection()->beforeExecuting(function (string $sql) use (&$insertedWinner): void {
            if (! $insertedWinner && str_contains($sql, 'on conflict ("id") do nothing')) {
                $insertedWinner = true;
                DB::table('school_profile')->insert(['id' => 1, 'name' => 'Winner', 'city' => 'Dubai']);
            }
        });

        $this->putJson(self::URI, ['name' => 'Updated winner'])
            ->assertOk()->assertJsonPath('data.name', 'Updated winner')->assertJsonPath('data.city', 'Dubai');
        $this->assertTrue($insertedWinner);
        $this->assertDatabaseCount('school_profile', 1);
    }

    public function test_two_postgresql_sessions_contend_on_the_singleton_without_committing_fixtures(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $name = 'school_profile_contention';
        $connection = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($connection);
        config(["database.connections.{$name}" => $connection, 'app.debug' => true]);
        Exceptions::fake();

        $competitor = DB::connection($name);

        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $name);
            $identity = $competitor->selectOne('SELECT host(inet_server_addr()) AS host, current_schema() AS schema_name');
            $this->assertSame(DatabaseSafetyGuard::EXPECTED_HOST, $identity->host);
            $this->assertSame('public', $identity->schema_name);

            $competitor->beginTransaction();
            $competitor->table('school_profile')->insert(['id' => 1, 'name' => 'Uncommitted competitor']);
            DB::statement("SET LOCAL lock_timeout = '500ms'");

            $this->putJson(self::URI, ['name' => 'Contending writer'])
                ->assertStatus(500)
                ->assertExactJson(['message' => 'The school profile is temporarily unavailable.']);

            Exceptions::assertReported(fn (QueryException $exception): bool => $exception->getCode() === '55P03'
                && str_contains($exception->getSql(), 'on conflict ("id") do nothing'));
        } finally {
            try {
                if ($competitor->transactionLevel() > 0) {
                    $competitor->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertDatabaseCount('school_profile', 0);
    }

    private function createUser(): User
    {
        return User::query()->create([
            'name' => 'School profile test user',
            'email' => 'profile-'.Str::uuid().'@example.test',
            'password' => self::PASSWORD,
        ]);
    }

    private function userWithPermissions(string ...$names): User
    {
        $user = $this->createUser();
        $role = Role::query()->forceCreate(['name' => 'profile-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
        $user->roles()->attach($role);

        foreach ($names as $name) {
            $permission = Permission::query()->forceCreate([
                'name' => $name, 'group' => 'school', 'display_name_ar' => 'صلاحية الاختبار',
            ]);
            $role->permissions()->attach($permission);
        }

        return $user;
    }

    private function enforceCsrf(): void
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
    }
}
