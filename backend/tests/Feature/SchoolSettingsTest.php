<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Tests\Support\DatabaseSafetyGuard;
use Tests\TestCase;

class SchoolSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private const URI = '/api/school/settings';

    private const TABLE = 'public.school_settings';

    private const TERMS_COUNT = 'academic.terms_count';

    private const ACTIVATION = 'security.rbac_activation';

    private const VIEW = 'school.settings.view';

    private const UPDATE = 'school.settings.update';

    private const PASSWORD = 'school-settings-test-password';

    private const UNAVAILABLE = ['message' => 'The school settings are temporarily unavailable.'];

    public function test_guest_get_and_put_return_json_unauthorized_with_csrf_enabled(): void
    {
        $this->enforceCsrf();

        $this->get(self::URI)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->call('PUT', self::URI, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"data":{"academic.terms_count":3}}')
            ->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);
    }

    public function test_school_admin_without_grants_is_denied_even_with_a_valid_csrf_token(): void
    {
        $this->enforceCsrf();
        $user = User::factory()->create();
        $role = Role::query()->forceCreate([
            'name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true,
        ]);
        $user->roles()->attach($role);
        $token = Str::random(40);

        $this->actingAs($user, 'web')->withSession(['_token' => $token])
            ->get(self::URI)->assertForbidden()->assertJsonStructure(['message']);
        $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 3]], ['X-CSRF-TOKEN' => $token])
            ->assertForbidden()->assertJsonStructure(['message']);

        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);
    }

    public function test_view_and_update_permissions_are_independent(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $this->getJson(self::URI)->assertForbidden();
        $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 2]])
            ->assertOk()->assertExactJson(['data' => [self::TERMS_COUNT => 2]]);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->getJson(self::URI)->assertOk()->assertExactJson(['data' => [self::TERMS_COUNT => 2]]);
        $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 4]])->assertForbidden();
        $this->assertSame('2', $this->termsSetting()->value);
    }

    public function test_get_before_initialization_returns_null_without_creating_a_row(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web')
            ->get(self::URI)->assertOk()
            ->assertExactJson(['data' => [self::TERMS_COUNT => null]])
            ->assertHeaderContains('Cache-Control', 'private')
            ->assertHeaderContains('Cache-Control', 'no-store');

        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);
    }

    public function test_first_put_stores_a_json_integer_and_get_returns_only_the_approved_key(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW, self::UPDATE), 'web');
        $payload = ['data' => [self::TERMS_COUNT => 1]];

        $this->putJson(self::URI, $payload)->assertOk()->assertExactJson($payload);
        $this->getJson(self::URI)->assertOk()->assertExactJson($payload);

        $setting = $this->termsSetting();
        $this->assertSame('1', $setting->value);
        $this->assertSame('integer', $setting->type);
        $this->assertSame('academic', $setting->group);
        $this->assertFalse($setting->is_public);
        $this->assertFalse($setting->is_system);
        $this->assertSame(1, DB::table(self::TABLE)->where('key', self::TERMS_COUNT)->count());
    }

    public function test_put_changes_an_existing_value_and_timestamp_without_changing_metadata(): void
    {
        DB::table(self::TABLE)->insert($this->termsFixture(1));
        $original = $this->termsSetting();

        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web')
            ->putJson(self::URI, ['data' => [self::TERMS_COUNT => 4]])
            ->assertOk()->assertExactJson(['data' => [self::TERMS_COUNT => 4]]);

        $updated = $this->termsSetting();
        $this->assertNotSame($original->updated_at, $updated->updated_at);
        $original->updated_at = $updated->updated_at;
        $original->value = '4';
        $this->assertEquals($original, $updated);
    }

    public function test_identical_put_preserves_the_existing_row_and_its_timestamps(): void
    {
        DB::table(self::TABLE)->insert($this->termsFixture(3));
        $original = $this->termsSetting();
        $payload = ['data' => [self::TERMS_COUNT => 3]];

        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web')
            ->putJson(self::URI, $payload)->assertOk()->assertExactJson($payload);

        $this->assertEquals($original, $this->termsSetting());
        $this->assertSame(1, DB::table(self::TABLE)->where('key', self::TERMS_COUNT)->count());
    }

    public function test_put_rejects_out_of_range_and_non_integer_json_values(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');

        foreach ([0, 5, '3', null, true, false, 3.0, 3.5, [3], (object) ['value' => 3]] as $value) {
            $json = json_encode(['data' => [self::TERMS_COUNT => $value]], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
            $this->call('PUT', self::URI, [], [], [], ['CONTENT_TYPE' => 'application/json'], $json)
                ->assertUnprocessable()->assertJsonValidationErrors('terms_count');
        }

        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);
    }

    public function test_put_requires_a_single_data_object_with_the_literal_dotted_key(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');

        foreach ([
            [self::TERMS_COUNT => 3],
            ['data' => (object) []],
            ['data' => [3]],
            ['data' => ['academic' => ['terms_count' => 3]]],
            ['data' => [self::TERMS_COUNT => 3], 'extra' => true],
        ] as $payload) {
            $this->putJson(self::URI, $payload)->assertUnprocessable()->assertJsonValidationErrors('data');
        }

        $this->putJson(self::URI.'?source=unapproved', ['data' => [self::TERMS_COUNT => 3]])
            ->assertUnprocessable()->assertJsonValidationErrors('data');

        foreach ([
            '{"data":{"security.rbac_activation":true},"data":{"academic.terms_count":3}}',
            '{"data":{"academic.terms_count":null,"academic.terms_count":3}}',
        ] as $json) {
            $this->call('PUT', self::URI, [], [], [], ['CONTENT_TYPE' => 'application/json'], $json)
                ->assertUnprocessable()->assertJsonValidationErrors('data');
        }

        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);
    }

    public function test_put_rejects_metadata_fields_and_applies_no_partial_update(): void
    {
        DB::table(self::TABLE)->insert($this->termsFixture(1));
        $original = $this->termsSetting();
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');

        foreach ([
            'id' => 9, 'key' => 'forged', 'type' => 'string', 'group' => 'security',
            'is_public' => true, 'is_system' => true, 'description' => 'forged',
            'created_at' => '2025-01-02', 'updated_at' => '2025-01-02',
        ] as $field => $value) {
            $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 4, $field => $value]])
                ->assertUnprocessable()->assertJsonValidationErrors('data');
        }

        $this->assertEquals($original, $this->termsSetting());
    }

    public function test_protected_and_unknown_settings_remain_hidden_and_unchanged_with_misleading_flags(): void
    {
        DB::table(self::TABLE)->insert([
            ['key' => self::ACTIVATION, 'value' => '{"catalog_version":1}', 'type' => 'json', 'group' => 'security', 'is_public' => false, 'is_system' => true],
            ['key' => 'private.unlisted', 'value' => '"internal fixture"', 'type' => 'string', 'group' => 'general', 'is_public' => true, 'is_system' => false],
        ]);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::UPDATE), 'web');
        $this->getJson(self::URI)->assertOk()->assertExactJson(['data' => [self::TERMS_COUNT => null]]);

        $reserved = DB::table(self::TABLE)->whereIn('key', [self::ACTIVATION, 'private.unlisted']);
        DB::table(self::TABLE)->where('key', self::ACTIVATION)->update(['is_public' => true, 'is_system' => false]);
        $original = $reserved->orderBy('key')->get()->all();

        $unknown = $this->putJson(self::URI, ['data' => ['private.unlisted' => 'changed']])
            ->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->putJson(self::URI, ['data' => [self::ACTIVATION => 'changed']])
            ->assertUnprocessable()->assertExactJson($unknown->json());
        $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 3, self::ACTIVATION => 'changed']])
            ->assertUnprocessable()->assertExactJson($unknown->json());
        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);

        $payload = ['data' => [self::TERMS_COUNT => 3]];
        $this->putJson(self::URI, $payload)->assertOk()->assertExactJson($payload);
        $this->getJson(self::URI)->assertOk()->assertExactJson($payload);
        $this->assertEquals($original, $reserved->get()->all());
    }

    public function test_put_checks_the_media_type_and_rejects_malformed_json(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $json = '{"data":{"academic.terms_count":3}}';

        $this->call('PUT', self::URI, [], [], [], ['CONTENT_TYPE' => 'text/plain'], $json)
            ->assertStatus(415)->assertJsonStructure(['message']);
        $this->call('PUT', self::URI, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"data":')
            ->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);

        $this->call('PUT', self::URI, [], [], [], ['CONTENT_TYPE' => 'application/json; charset=UTF-8'], $json)
            ->assertOk()->assertExactJson(['data' => [self::TERMS_COUNT => 3]]);
    }

    public function test_put_enforces_csrf_for_an_authenticated_session(): void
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
        $payload = ['data' => [self::TERMS_COUNT => 3]];

        $this->putJson(self::URI, $payload, ['X-CSRF-TOKEN' => Str::random(40)])
            ->assertStatus(419)->assertJsonPath('message', 'CSRF token mismatch.');
        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);

        $session->flush();
        Auth::forgetGuards();
        $this->putJson(self::URI, $payload, ['X-CSRF-TOKEN' => $token])->assertOk()->assertExactJson($payload);
    }

    public function test_database_error_after_an_insert_rolls_back_the_new_row(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        config(['app.debug' => true]);
        Exceptions::fake();
        DB::listen(function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'insert into "public"."school_settings"')) {
                $query->connection->select('SELECT 1 / 0');
            }
        });

        $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 3]])
            ->assertStatus(500)->assertExactJson(self::UNAVAILABLE);

        Exceptions::assertReported(fn (QueryException $exception): bool => $exception->getCode() === '22012');
        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);
    }

    public function test_insert_conflict_uses_the_existing_row_without_creating_a_duplicate(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $winnerId = null;
        DB::connection()->beforeExecuting(function (string $sql) use (&$winnerId): void {
            if ($winnerId === null && str_contains($sql, 'on conflict ("key") do nothing')) {
                $winnerId = DB::table(self::TABLE)->insertGetId($this->termsFixture(2));
            }
        });

        $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 4]])
            ->assertOk()->assertExactJson(['data' => [self::TERMS_COUNT => 4]]);

        $setting = $this->termsSetting();
        $this->assertNotNull($winnerId);
        $this->assertSame($winnerId, $setting->id);
        $this->assertSame('4', $setting->value);
        $this->assertSame(1, DB::table(self::TABLE)->where('key', self::TERMS_COUNT)->count());
    }

    public function test_two_postgresql_sessions_contend_on_the_unique_key_without_committing_fixtures(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        $name = 'school_settings_contention';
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
            $competitor->table(self::TABLE)->insert($this->termsFixture(2));
            DB::statement("SET LOCAL lock_timeout = '500ms'");

            $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 3]])
                ->assertStatus(500)->assertExactJson(self::UNAVAILABLE);
            Exceptions::assertReported(fn (QueryException $exception): bool => $exception->getCode() === '55P03'
                && str_contains($exception->getSql(), 'on conflict ("key") do nothing'));
        } finally {
            try {
                if ($competitor->transactionLevel() > 0) {
                    $competitor->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }

        $this->assertDatabaseMissing(self::TABLE, ['key' => self::TERMS_COUNT]);
    }

    public function test_existing_setting_with_mismatched_metadata_is_neither_exposed_nor_overwritten(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW, self::UPDATE), 'web');
        $fixture = $this->termsFixture(2);
        DB::table(self::TABLE)->insert($fixture);
        $query = DB::table(self::TABLE)->where('key', self::TERMS_COUNT);

        foreach (['type' => 'string', 'group' => 'security', 'is_public' => true, 'is_system' => true] as $field => $value) {
            $query->update(array_replace($fixture, [$field => $value]));
            $original = $this->termsSetting();

            $this->getJson(self::URI)->assertStatus(500)->assertExactJson(self::UNAVAILABLE);
            $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 3]])
                ->assertStatus(500)->assertExactJson(self::UNAVAILABLE);
            $this->assertEquals($original, $this->termsSetting());
        }
    }

    public function test_setting_changes_leave_the_school_profile_rbac_and_academic_records_unchanged(): void
    {
        $this->actingAs($this->userWithPermissions(self::UPDATE), 'web');
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'School fixture', 'timezone' => 'Asia/Dubai']);
        $yearId = DB::table('academic_years')->insertGetId([
            'name' => 'Existing school year', 'start_date' => '2025-09-01', 'end_date' => '2026-06-30',
        ]);
        DB::table('academic_terms')->insert([
            'academic_year_id' => $yearId, 'name_ar' => 'الفصل الأول', 'term_order' => 1,
            'start_date' => '2025-09-01', 'end_date' => '2025-12-20',
        ]);
        $tables = ['school_profile', 'users', 'roles', 'permissions', 'role_user', 'permission_role', 'academic_years', 'academic_terms'];
        $baseline = [];
        foreach ($tables as $table) {
            $baseline[$table] = DB::table($table)->get()->all();
        }

        $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 4]])->assertOk();
        $this->putJson(self::URI, ['data' => [self::TERMS_COUNT => 2]])->assertOk();

        foreach ($tables as $table) {
            $this->assertEqualsCanonicalizing($baseline[$table], DB::table($table)->get()->all());
        }
    }

    private function termsFixture(int $value): array
    {
        return [
            'key' => self::TERMS_COUNT, 'value' => (string) $value, 'type' => 'integer', 'group' => 'academic',
            'is_public' => false, 'is_system' => false, 'description' => 'Existing setting description',
            'created_at' => '2025-01-01 00:00:00+00', 'updated_at' => '2025-01-01 00:00:00+00',
        ];
    }

    private function termsSetting(): ?object
    {
        return DB::table(self::TABLE)->where('key', self::TERMS_COUNT)->first();
    }

    private function userWithPermissions(string ...$names): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'settings-'.Str::uuid(), 'display_name_ar' => 'دور الاختبار']);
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
