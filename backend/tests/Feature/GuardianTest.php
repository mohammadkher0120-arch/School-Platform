<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\DatabaseSafetyGuard;
use Tests\TestCase;

class GuardianTest extends TestCase
{
    use DatabaseTransactions;

    private const PATH = '/api/academic/guardians';

    private const VIEW = 'academic.guardians.view';

    private const MANAGE = 'academic.guardians.manage';

    private const PRIVATE_CACHE = 'no-store, private';

    private const PASSWORD = 'guardian-fixture-password';

    public function test_guardian_routes_require_authentication_and_explicit_grants(): void
    {
        $this->enforceCsrf();
        $profile = self::PATH.'/1';
        $links = $profile.'/students';
        foreach ([$this->get(self::PATH), $this->get($profile), $this->get($links), $this->post(self::PATH),
            $this->patch($profile), $this->post($links)] as $response) {
            $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }

        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]));
        $this->actingAs($admin, 'web');
        $this->get($links)->assertForbidden()->assertExactJson(['message' => 'This action is unauthorized.']);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->get(self::PATH)->assertOk();
        foreach ([$this->post(self::PATH), $this->patch($profile), $this->post($links)] as $response) {
            $response->assertForbidden()->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        }
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->get($profile)->assertForbidden();
        $this->get($links)->assertForbidden();
    }

    public function test_creates_and_updates_a_profile_without_exposing_identification_or_linking_accounts(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $payload = [
            'name_ar' => ' ولي اختبار ', 'name_en' => 'Fixture Guardian', 'national_id' => 'FIXTURE-ID',
            'primary_phone' => '+1 555 0100', 'email' => 'guardian@example.test', 'address' => "Unit \"A\": upstairs\nSecond line",
        ];
        $created = $this->postJson(self::PATH, $payload)->assertCreated()->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $id = $created->json('data.id');
        $this->assertIsString($id);
        $summary = ['id' => $id, 'name_ar' => 'ولي اختبار', 'name_en' => 'Fixture Guardian', 'is_active' => true];
        $created->assertExactJson(['data' => $summary]);

        $this->patchJson(self::PATH.'/'.$id, ['occupation' => 'Fixture occupation', 'email' => null])
            ->assertOk()->assertExactJson(['data' => $summary]);
        $this->assertDatabaseHas('guardians', [
            'id' => $id, 'national_id' => 'FIXTURE-ID', 'user_id' => null, 'occupation' => 'Fixture occupation', 'email' => null,
        ]);
        $this->postJson(self::PATH, ['name_ar' => 'ولي آخر', 'primary_phone' => $payload['primary_phone']])->assertCreated();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('guardian_student', 0);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->get(self::PATH.'/'.$id)->assertOk()->assertHeader('Cache-Control', self::PRIVATE_CACHE)->assertExactJson(['data' => [
            ...$summary, 'primary_phone' => $payload['primary_phone'], 'secondary_phone' => null,
            'email' => null, 'occupation' => 'Fixture occupation', 'address' => $payload['address'],
            'national_id' => $payload['national_id'], 'user_id' => null,
        ]]);
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('data.0', $summary);
    }

    public function test_rejects_ambiguous_payloads_and_server_controlled_fields(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->post(self::PATH, ['name_ar' => 'ولي اختبار'])->assertStatus(415);
        foreach (['user_id', 'is_active', 'deleted_at', 'id', 'created_at', 'unknown'] as $field) {
            $this->postJson(self::PATH, ['name_ar' => 'ولي اختبار', $field => '1'])
                ->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $duplicate = '{"name_ar":"First","\u006eame_ar":"Second"}';
        $this->call('POST', self::PATH, [], [], [], ['CONTENT_TYPE' => 'application/json'], $duplicate)
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson(self::PATH.'?user_id=1', ['name_ar' => 'ولي اختبار'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson(self::PATH, ['name_en' => 'Fixture'])->assertUnprocessable()->assertJsonValidationErrors('name_ar');
        $this->postJson(self::PATH, ['name_ar' => 'ولي اختبار', 'primary_phone' => 123, 'email' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors(['primary_phone', 'email']);
        $this->postJson(self::PATH, ['name_ar' => "Invalid\0fixture"])->assertUnprocessable()->assertJsonValidationErrors('name_ar');

        $link = self::PATH.'/1/students';
        $data = ['student_id' => '2', 'relationship_type' => 'mother'];
        foreach (['is_active', 'guardian_id'] as $field) {
            $this->postJson($link, [...$data, $field => true])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $this->postJson($link, [...$data, 'student_id' => 2, 'is_primary_contact' => '1', 'is_emergency_contact' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('is_emergency_contact');
        $this->postJson($link, [...$data, 'student_id' => 2, 'is_primary_contact' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors(['student_id', 'is_primary_contact']);
        $this->postJson($link, [...$data, 'relationship_type' => str_repeat('a', 51)])
            ->assertUnprocessable()->assertJsonValidationErrors('relationship_type');
        $this->assertDatabaseCount('guardians', 0);
        $this->assertDatabaseCount('guardian_student', 0);
    }

    public function test_identification_remains_reserved_after_soft_deletion_and_a_conflicting_update_rolls_back(): void
    {
        config(['app.debug' => true]);
        $deleted = $this->guardian(['national_id' => 'PRIVATE-FIXTURE-ID', 'deleted_at' => now()]);
        $target = $this->guardian(['national_id' => 'OTHER-FIXTURE-ID']);
        $before = DB::table('guardians')->find($target);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        Log::shouldReceive('error')->twice()->with('Guardian request failed.', [
            'exception_type' => UniqueConstraintViolationException::class, 'sqlstate' => '23505',
        ]);
        $expected = ['message' => 'A guardian with that identification already exists.'];
        $this->getJson(self::PATH.'/'.$deleted)->assertNotFound()->assertExactJson(['message' => 'The guardian resource was not found.']);
        $this->postJson(self::PATH, ['name_ar' => 'ولي اختبار', 'national_id' => 'PRIVATE-FIXTURE-ID'])
            ->assertConflict()->assertExactJson($expected)->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->patchJson(self::PATH.'/'.$target, ['name_ar' => 'اسم مختلف', 'national_id' => 'PRIVATE-FIXTURE-ID'])
            ->assertConflict()->assertExactJson($expected);
        $this->assertEquals($before, DB::table('guardians')->find($target));
        $this->assertDatabaseCount('guardians', 2);
    }

    public function test_session_authenticated_link_creation_requires_csrf(): void
    {
        $guardian = $this->guardian();
        $student = $this->student();
        $user = $this->userWithPermissions(self::MANAGE);
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $id = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $id);

        $path = self::PATH.'/'.$guardian.'/students';
        $payload = ['student_id' => $student, 'relationship_type' => 'mother'];
        $this->postJson($path, $payload)->assertStatus(419)->assertExactJson(['message' => 'CSRF token mismatch.']);
        $this->assertDatabaseCount('guardian_student', 0);
        $session->flush();
        Auth::forgetGuards();
        $this->postJson($path, $payload, ['X-CSRF-TOKEN' => $token])->assertCreated();
        $this->assertDatabaseCount('guardian_student', 1);
    }

    public function test_links_respect_primary_and_pair_uniqueness_and_preserve_history(): void
    {
        $historicalGuardian = $this->guardian();
        $guardian = $this->guardian();
        $other = $this->guardian();
        $student = $this->student();
        $historicalId = (string) DB::table('guardian_student')->insertGetId([
            'guardian_id' => $historicalGuardian, 'student_id' => $student, 'relationship_type' => 'father',
            'is_primary_contact' => true, 'is_active' => false,
        ]);
        $history = DB::table('guardian_student')->find($historicalId);
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $primary = ['student_id' => $student, 'relationship_type' => 'mother', 'is_primary_contact' => true, 'is_emergency_contact' => true];
        $path = self::PATH.'/'.$guardian.'/students';
        $response = $this->postJson($path, $primary)->assertCreated()->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $id = $response->json('data.id');
        $this->assertIsString($id);
        $data = [
            'id' => $id, 'guardian_id' => $guardian, ...$primary, 'has_custody' => false, 'can_pickup' => false, 'is_active' => true,
        ];
        $response->assertExactJson(['data' => $data]);
        $this->assertDatabaseHas('guardian_student', $data);

        $this->postJson(self::PATH.'/'.$historicalGuardian.'/students', $primary)->assertConflict()
            ->assertExactJson(['message' => 'This guardian and student already have a relationship record.']);
        $this->postJson($path, $primary)->assertConflict();
        $this->postJson(self::PATH.'/'.$other.'/students', $primary)->assertConflict()
            ->assertExactJson(['message' => 'The student already has an active primary contact.']);
        $this->postJson(self::PATH.'/'.$other.'/students', ['student_id' => $student, 'relationship_type' => 'uncle'])
            ->assertCreated()->assertJsonPath('data.is_primary_contact', false)->assertJsonPath('data.is_emergency_contact', false);
        $this->assertEquals($history, DB::table('guardian_student')->find($historicalId));

        DB::table('students')->where('id', $student)->update(['deleted_at' => now()]);
        $this->getJson($path)->assertOk()->assertExactJson(['data' => [$data], 'meta' => ['next_after_id' => null]]);
        $this->getJson(self::PATH.'/'.$historicalGuardian.'/students')->assertOk()->assertJsonPath('data.0.id', $historicalId)
            ->assertJsonPath('data.0.is_active', false)->assertJsonCount(1, 'data');
        $this->deleteJson($path)->assertMethodNotAllowed();
        $this->assertDatabaseCount('guardian_student', 3);
    }

    public function test_new_links_require_existing_active_profiles(): void
    {
        $guardian = $this->guardian();
        $student = $this->student();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $path = self::PATH.'/'.$guardian.'/students';
        $payload = ['student_id' => $student, 'relationship_type' => 'legal_guardian'];
        $this->postJson($path, [...$payload, 'student_id' => '9223372036854775807'])->assertNotFound();
        DB::table('guardians')->where('id', $guardian)->update(['is_active' => false]);
        $this->postJson($path, $payload)->assertConflict();
        DB::table('guardians')->where('id', $guardian)->update(['is_active' => true]);
        DB::table('students')->where('id', $student)->update(['status' => 'withdrawn']);
        $this->postJson($path, $payload)->assertConflict();
        DB::table('students')->where('id', $student)->update(['status' => 'active', 'deleted_at' => now()]);
        $this->postJson($path, $payload)->assertNotFound();
        DB::table('students')->where('id', $student)->update(['deleted_at' => null]);
        DB::table('guardians')->where('id', $guardian)->update(['deleted_at' => now()]);
        $this->postJson($path, $payload)->assertNotFound();
        $this->assertDatabaseCount('guardian_student', 0);
    }

    public function test_profile_listing_has_a_private_keyset_cursor_and_omits_soft_deleted_profiles(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $rows = [];
        $base = 9223372036854775756;
        for ($i = 0; $i <= 51; $i++) {
            $rows[] = ['id' => $base + $i, 'name_ar' => 'ولي اختبار', 'deleted_at' => $i === 0 ? now() : null];
        }
        DB::table('guardians')->insert(array_reverse($rows));
        $cursor = (string) ($base + 50);
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(50, 'data')
            ->assertJsonPath('data.0.id', (string) ($base + 1))->assertJsonPath('meta.next_after_id', $cursor);
        $this->getJson(self::PATH.'?after_id='.$cursor)->assertOk()->assertExactJson([
            'data' => [['id' => '9223372036854775807', 'name_ar' => 'ولي اختبار', 'name_en' => null, 'is_active' => true]],
            'meta' => ['next_after_id' => null],
        ]);
        $this->getJson(self::PATH.'?after_id=1&after_id=2')->assertUnprocessable()->assertJsonValidationErrors('after_id');
    }

    public function test_postgresql_primary_index_failure_is_redacted_and_rolls_back_the_transaction(): void
    {
        config(['app.debug' => true]);
        $guardian = $this->guardian();
        $other = $this->guardian();
        $student = $this->student();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        Log::shouldReceive('error')->once()->with('Guardian request failed.', [
            'exception_type' => UniqueConstraintViolationException::class, 'sqlstate' => '23505',
        ]);
        $injected = false;
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$injected, $other, $student): void {
            if (! $injected && str_starts_with($sql, 'insert into "public"."guardian_student"')) {
                $injected = true;
                DB::table('public.guardian_student')->insert([
                    'guardian_id' => $other, 'student_id' => $student, 'relationship_type' => 'father', 'is_primary_contact' => true,
                ]);
            }
        });
        $this->postJson(self::PATH.'/'.$guardian.'/students', [
            'student_id' => $student, 'relationship_type' => 'mother', 'is_primary_contact' => true,
        ])->assertConflict()->assertExactJson(['message' => 'The student already has an active primary contact.'])
            ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertTrue($injected);
        $this->assertDatabaseCount('guardian_student', 0);
    }

    public function test_nowait_table_contention_returns_a_private_conflict_without_writes(): void
    {
        $guardian = $this->guardian();
        $student = $this->student();
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        Log::shouldReceive('error')->once()->with('Guardian request failed.', [
            'exception_type' => QueryException::class, 'sqlstate' => '55P03',
        ]);
        $name = 'guardian_link_contention';
        $config = config('database.connections.pgsql');
        DatabaseSafetyGuard::validateConfiguration($config);
        config(["database.connections.{$name}" => $config]);
        $other = DB::connection($name);
        try {
            DatabaseSafetyGuard::validateLiveSession($this->app, $name);
            $session = $other->selectOne('SELECT host(inet_server_addr()) AS host, current_schema() AS schema_name');
            $this->assertSame(DatabaseSafetyGuard::EXPECTED_HOST, $session->host);
            $this->assertSame('public', $session->schema_name);
            $other->beginTransaction();
            $other->statement('LOCK TABLE public.guardian_student IN SHARE MODE NOWAIT');

            $this->postJson(self::PATH.'/'.$guardian.'/students', ['student_id' => $student, 'relationship_type' => 'mother'])
                ->assertConflict()->assertExactJson(['message' => 'The guardian request conflicts with another change.'])
                ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        } finally {
            try {
                if ($other->transactionLevel() > 0) {
                    $other->rollBack();
                }
            } finally {
                DB::purge($name);
            }
        }
        $this->assertDatabaseCount('guardian_student', 0);
    }

    private function guardian(array $attributes = []): string
    {
        return (string) DB::table('guardians')->insertGetId(['name_ar' => 'ولي اختبار', ...$attributes]);
    }

    private function student(): string
    {
        return (string) DB::table('students')->insertGetId([
            'name_ar' => 'طالب اختبار', 'student_number' => (string) Str::uuid(),
        ]);
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => 'guardian-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $permission = Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']);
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
