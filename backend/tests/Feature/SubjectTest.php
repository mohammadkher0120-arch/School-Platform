<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubjectTest extends TestCase
{
    use DatabaseTransactions;

    private const PATH = '/api/academic/subjects';

    private const VIEW = 'academic.subjects.view';

    private const MANAGE = 'academic.subjects.manage';

    public function test_routes_require_authentication_explicit_grants_and_csrf_for_writes(): void
    {
        $path = self::PATH.'/1';
        foreach ([$this->get(self::PATH), $this->get($path), $this->post(self::PATH), $this->patch($path)] as $response) {
            $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.'])
                ->assertHeader('Cache-Control', 'no-store, private');
        }
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->forceCreate(['name' => 'school_admin', 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]));
        $this->actingAs($admin, 'web');
        $this->get($path)->assertForbidden()->assertExactJson(['message' => 'This action is unauthorized.']);

        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $this->get(self::PATH)->assertOk();
        $this->postJson(self::PATH, $this->subject())->assertForbidden();
        $this->patchJson($path, ['is_active' => false])->assertForbidden();

        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->get($path)->assertForbidden();
        $this->deleteJson($path)->assertMethodNotAllowed();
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
        $this->postJson(self::PATH, $this->subject())->assertStatus(419)->assertExactJson(['message' => 'CSRF token mismatch.']);
        $this->patchJson($path, ['is_active' => false])->assertStatus(419);
        $this->assertDatabaseCount('subjects', 0);
    }

    public function test_creates_updates_and_deactivates_without_changing_existing_curriculum_or_writing_a_no_op(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW, self::MANAGE), 'web');
        $created = $this->postJson(self::PATH, ['code' => ' MATH ', 'name_ar' => ' رياضيات ', 'name_en' => 'Mathematics'])
            ->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        $id = $created->json('data.id');
        $this->assertIsString($id);
        $data = ['id' => $id, 'code' => 'MATH', 'name_ar' => 'رياضيات', 'name_en' => 'Mathematics', 'is_active' => true];
        $created->assertExactJson(['data' => $data]);
        $this->assertDatabaseCount('curriculum_subjects', 0);
        $this->postJson(self::PATH, ['code' => 'SCI', 'name_ar' => 'علوم', 'is_active' => false])->assertCreated()
            ->assertJsonPath('data.is_active', false);

        $year = DB::table('academic_years')->insertGetId(['name' => '2026/2027', 'start_date' => '2026-09-01', 'end_date' => '2027-06-30']);
        $stage = DB::table('educational_stages')->insertGetId(['code' => 'primary', 'name_ar' => 'مرحلة اختبار', 'display_order' => 1]);
        $grade = DB::table('grade_levels')->insertGetId(['educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'صف اختبار', 'level_order' => 1]);
        DB::table('curriculum_subjects')->insert(['academic_year_id' => $year, 'grade_level_id' => $grade, 'subject_id' => $id]);
        $curriculum = DB::table('curriculum_subjects')->sole();

        $path = self::PATH.'/'.$id;
        $data['name_en'] = null;
        $data['is_active'] = false;
        $this->patchJson($path, ['name_en' => null, 'is_active' => false])->assertOk()->assertExactJson(['data' => $data]);
        $this->assertEquals($curriculum, DB::table('curriculum_subjects')->sole());
        $this->get($path)->assertOk()->assertExactJson(['data' => $data]);
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('data.0.is_active', false);

        $writes = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$writes): void {
            if (preg_match('/\A\s*(insert|update|delete|truncate)\b/i', $sql)) {
                $writes[] = $sql;
            }
        });
        $this->patchJson($path, ['name_ar' => ' رياضيات ', 'name_en' => null, 'is_active' => false])
            ->assertOk()->assertExactJson(['data' => $data]);
        $this->assertSame([], $writes);

        $data['is_active'] = true;
        $this->patchJson($path, ['is_active' => true])->assertOk()->assertExactJson(['data' => $data]);
        $this->assertEquals($curriculum, DB::table('curriculum_subjects')->sole());
    }

    public function test_rejects_invalid_json_fields_lengths_and_non_boolean_status(): void
    {
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        $this->post(self::PATH, $this->subject())->assertStatus(415);
        foreach (['id', 'created_at', 'curriculum_subjects', 'unknown'] as $field) {
            $this->postJson(self::PATH, $this->subject() + [$field => 1])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $duplicate = '{"code":"MATH","name_ar":"First","\u006eame_ar":"Second"}';
        $this->call('POST', self::PATH, [], [], [], ['CONTENT_TYPE' => 'application/json'], $duplicate)
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson(self::PATH, ['name_ar' => 'رياضيات'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(self::PATH, [
            'code' => str_repeat('a', 51), 'name_ar' => str_repeat('a', 151), 'name_en' => str_repeat('a', 151), 'is_active' => 'false',
        ])->assertUnprocessable()->assertJsonValidationErrors(['code', 'name_ar', 'name_en', 'is_active']);
        $this->postJson(self::PATH, $this->subject() + ['name_en' => "a\0b"])->assertUnprocessable()->assertJsonValidationErrors('name_en');
        $this->patchJson(self::PATH.'/1', ['code' => 'NEW'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson(self::PATH.'/1', ['is_active' => null])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->assertDatabaseCount('subjects', 0);
    }

    public function test_database_duplicate_code_conflict_is_redacted_and_leaves_the_original_record_intact(): void
    {
        config(['app.debug' => true]);
        $this->actingAs($this->userWithPermissions(self::MANAGE), 'web');
        DB::table('subjects')->insert($this->subject() + ['is_active' => false]);
        $original = DB::table('subjects')->sole();
        Log::shouldReceive('error')->once()->with('Subject request failed.', [
            'exception_type' => UniqueConstraintViolationException::class, 'sqlstate' => '23505',
        ]);
        $this->postJson(self::PATH, ['code' => ' MATH ', 'name_ar' => 'اسم مختلف'])->assertConflict()
            ->assertExactJson(['message' => 'A subject with that code already exists.'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertEquals($original, DB::table('subjects')->sole());
    }

    public function test_list_uses_deterministic_bigint_keyset_pagination(): void
    {
        $this->actingAs($this->userWithPermissions(self::VIEW), 'web');
        $base = 9223372036854775757;
        $rows = [];
        for ($offset = 0; $offset <= 50; $offset++) {
            $rows[] = ['id' => $base + $offset, 'code' => 'SUB-'.$offset, 'name_ar' => 'مادة اختبار'];
        }
        DB::table('subjects')->insert(array_reverse($rows));
        $cursor = (string) ($base + 49);
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(50, 'data')
            ->assertJsonPath('data.0.id', (string) $base)->assertJsonPath('meta.next_after_id', $cursor);
        $this->getJson(self::PATH.'?after_id='.$cursor)->assertOk()->assertExactJson([
            'data' => [['id' => '9223372036854775807', 'code' => 'SUB-50', 'name_ar' => 'مادة اختبار', 'name_en' => null, 'is_active' => true]],
            'meta' => ['next_after_id' => null],
        ]);
        $this->get(self::PATH.'/9223372036854775808')->assertNotFound()->assertExactJson(['message' => 'The subject was not found.']);
        $this->getJson(self::PATH.'?after_id=1&after_id=2')->assertUnprocessable()->assertJsonValidationErrors('after_id');
    }

    private function subject(): array
    {
        return ['code' => 'MATH', 'name_ar' => 'رياضيات'];
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'subject-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
