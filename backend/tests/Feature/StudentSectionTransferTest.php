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

class StudentSectionTransferTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'transfer-fixture-password';

    private const PRIVATE_CACHE = 'no-store, private';

    public function test_transfers_an_active_enrollment_and_preserves_the_history_across_a_second_transfer(): void
    {
        $fixture = $this->createTransferFixture();
        $actor = $this->userWithPermission();
        $this->actingAs($actor, 'web');
        $sectionLocks = [];
        DB::connection('pgsql')->beforeExecuting(function (string $sql) use (&$sectionLocks): void {
            if (str_contains($sql, 'from "public"."class_sections"') && str_contains($sql, 'for update nowait')) {
                $sectionLocks[] = $sql;
            }
        });

        $response = $this->postJson($this->path($fixture['year'], $fixture['enrollment']), $this->payload($fixture['destination']))
            ->assertCreated()->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $destinationEnrollment = $response->json('data.to_enrollment_id');
        $auditId = $response->json('data.id');
        $this->assertIsString($destinationEnrollment);
        $this->assertIsString($auditId);
        $response->assertExactJson(['data' => [
            'id' => $auditId,
            'student_id' => $fixture['student'],
            'academic_year_id' => $fixture['year'],
            'from_enrollment_id' => $fixture['enrollment'],
            'to_enrollment_id' => $destinationEnrollment,
            'from_class_section_id' => $fixture['origin'],
            'to_class_section_id' => $fixture['destination'],
            'transfer_date' => '2026-11-01',
        ]]);
        $this->assertCount(1, $sectionLocks);
        $this->assertStringContainsString('where "id" in (?, ?) order by "id" asc for update nowait', $sectionLocks[0]);
        $this->assertDatabaseHas('student_enrollments', [
            'id' => $fixture['enrollment'], 'class_section_id' => $fixture['origin'], 'status' => 'transferred',
            'enrollment_date' => '2026-10-01', 'end_date' => '2026-11-01', 'notes' => 'Original fixture notes',
        ]);
        $this->assertDatabaseHas('student_enrollments', [
            'id' => $destinationEnrollment, 'student_id' => $fixture['student'], 'academic_year_id' => $fixture['year'],
            'class_section_id' => $fixture['destination'], 'grade_level_id' => $fixture['grade'], 'status' => 'active',
            'enrollment_type' => 'transfer_internal', 'enrollment_date' => '2026-11-01', 'end_date' => null, 'notes' => null,
        ]);
        $this->assertDatabaseHas('student_section_transfers', [
            'id' => $auditId, 'student_id' => $fixture['student'], 'academic_year_id' => $fixture['year'],
            'from_enrollment_id' => $fixture['enrollment'], 'to_enrollment_id' => $destinationEnrollment,
            'from_class_section_id' => $fixture['origin'], 'to_class_section_id' => $fixture['destination'],
            'transfer_date' => '2026-11-01', 'reason' => null, 'transferred_by_user_id' => $actor->getKey(),
        ]);
        $originalAudit = DB::table('student_section_transfers')->find($auditId);
        $originalEnrollment = DB::table('student_enrollments')->find($fixture['enrollment']);

        $this->postJson($this->path($fixture['year'], $fixture['enrollment']), $this->payload($fixture['destination']))->assertConflict();
        $this->postJson($this->path($fixture['year'], $destinationEnrollment), $this->payload($fixture['origin'], '2027-06-30'))
            ->assertCreated()->assertJsonPath('data.from_enrollment_id', $destinationEnrollment);

        $this->assertEquals($originalAudit, DB::table('student_section_transfers')->find($auditId));
        $this->assertEquals($originalEnrollment, DB::table('student_enrollments')->find($fixture['enrollment']));
        $this->assertDatabaseHas('student_enrollments', [
            'id' => $destinationEnrollment, 'status' => 'transferred', 'end_date' => '2027-06-30',
        ]);
        $this->assertSame(1, DB::table('student_enrollments')->where('student_id', $fixture['student'])->where('status', 'active')->count());
        $this->assertDatabaseCount('student_enrollments', 3);
        $this->assertDatabaseCount('student_section_transfers', 2);
    }

    public function test_guests_and_school_administrators_with_only_view_permission_cannot_transfer(): void
    {
        $this->enforceCsrf();
        $path = $this->path('1', '1');
        $this->postJson($path, $this->payload('2'))->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.'])->assertHeader('Cache-Control', self::PRIVATE_CACHE);

        $admin = $this->userWithPermission('academic.enrollments.view', 'school_admin');
        $this->actingAs($admin, 'web');
        $this->postJson($path, $this->payload('2'))->assertForbidden()
            ->assertExactJson(['message' => 'This action is unauthorized.'])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertDatabaseCount('student_section_transfers', 0);
    }

    public function test_session_authenticated_transfer_requires_a_valid_csrf_token(): void
    {
        $fixture = $this->createTransferFixture();
        $user = $this->userWithPermission();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $token = $session->token();
        $session->flush();
        Auth::forgetGuards();
        $this->enforceCsrf();
        $this->withCredentials()->withCookie($session->getName(), $sessionId);

        $path = $this->path($fixture['year'], $fixture['enrollment']);
        $payload = $this->payload($fixture['destination']);
        $this->postJson($path, $payload)->assertStatus(419)
            ->assertExactJson(['message' => 'CSRF token mismatch.'])->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertDatabaseCount('student_section_transfers', 0);

        $session->flush();
        Auth::forgetGuards();
        $this->postJson($path, $payload, ['X-CSRF-TOKEN' => $token])->assertCreated();
    }

    public function test_transfer_requires_json_with_only_the_destination_and_date(): void
    {
        $this->actingAs($this->userWithPermission(), 'web');
        $path = $this->path('1', '1');
        $payload = $this->payload('2');
        $this->post($path, $payload)->assertStatus(415);
        foreach (['status', 'transferred_by_user_id', 'from_enrollment_id', 'reason', 'unknown'] as $field) {
            $this->postJson($path, [...$payload, $field => 'fixture'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        }
        $body = '{"to_class_section_id":"9","to_class_section_id":"2","transfer_date":"2026-11-01"}';
        $this->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson($path.'?status=transferred', $payload)->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson($path, $this->payload(2))->assertUnprocessable()->assertJsonValidationErrors('to_class_section_id');
        $this->postJson($path, $this->payload('9223372036854775808'))->assertUnprocessable()->assertJsonValidationErrors('to_class_section_id');
        $this->postJson($path, $this->payload('2', '2027-02-29'))->assertUnprocessable()->assertJsonValidationErrors('transfer_date');
        $this->postJson($path, ['transfer_date' => '2026-11-01'])->assertUnprocessable()->assertJsonValidationErrors('to_class_section_id');
        $this->postJson($path, ['to_class_section_id' => '2'])->assertUnprocessable()->assertJsonValidationErrors('transfer_date');
        $this->assertDatabaseCount('student_section_transfers', 0);
    }

    public function test_rejects_same_section_cross_year_cross_grade_and_invalid_dates(): void
    {
        $fixture = $this->createTransferFixture();
        $this->actingAs($this->userWithPermission(), 'web');
        $otherYear = (string) DB::table('academic_years')->insertGetId([
            'name' => '2027/2028', 'start_date' => '2027-09-01', 'end_date' => '2028-06-30',
        ]);
        $otherGrade = (string) DB::table('grade_levels')->insertGetId([
            'educational_stage_id' => $fixture['stage'], 'code' => 'G-2', 'name_ar' => 'صف آخر', 'level_order' => 2,
        ]);
        $crossYear = $this->createSection($otherYear, $fixture['grade']);
        $crossGrade = $this->createSection($fixture['year'], $otherGrade);
        $path = $this->path($fixture['year'], $fixture['enrollment']);

        $this->postJson($this->path($otherYear, $fixture['enrollment']), $this->payload($crossYear))->assertNotFound()
            ->assertExactJson(['message' => 'The enrollment resource was not found.']);
        $this->postJson($path, $this->payload('9223372036854775807'))->assertNotFound();
        $this->postJson($path, $this->payload($fixture['origin']))->assertConflict()
            ->assertExactJson(['message' => 'Choose a different class section.']);
        foreach ([$crossYear, $crossGrade] as $section) {
            $this->postJson($path, $this->payload($section))->assertConflict()
                ->assertExactJson(['message' => 'The destination section must belong to the same academic year and grade level.']);
        }
        foreach (['2026-08-31', '2026-09-30', '2027-07-01'] as $date) {
            $this->postJson($path, $this->payload($fixture['destination'], $date))->assertUnprocessable()->assertJsonValidationErrors('transfer_date');
        }
        $this->assertSourceUnchanged($fixture);
    }

    public function test_rejects_full_inactive_or_gender_incompatible_destinations_and_ignores_historical_seats(): void
    {
        $fixture = $this->createTransferFixture();
        $this->actingAs($this->userWithPermission(), 'web');
        $destination = DB::table('class_sections')->where('id', $fixture['destination']);
        $destination->update(['is_active' => false]);
        $path = $this->path($fixture['year'], $fixture['enrollment']);
        $payload = $this->payload($fixture['destination']);
        $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => 'The destination class section is inactive.']);

        $destination->update(['is_active' => true, 'gender' => 'girls']);
        $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => 'The student is not eligible for the destination class section.']);

        $destination->update(['gender' => 'boys', 'capacity' => 1]);
        $occupant = (string) DB::table('students')->insertGetId(['student_number' => (string) Str::uuid(), 'name_ar' => 'طالب اختبار آخر', 'gender' => 'male']);
        $seat = $this->createEnrollment($fixture['year'], $fixture['grade'], $fixture['destination'], $occupant);
        $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => 'The destination class section has reached capacity.']);
        $this->assertSourceUnchanged($fixture, enrollmentCount: 2);

        DB::table('student_enrollments')->where('id', $seat)->update(['status' => 'withdrawn', 'end_date' => '2026-10-31']);
        $this->postJson($path, $payload)->assertCreated();
        $this->assertDatabaseHas('student_enrollments', ['id' => $seat, 'status' => 'withdrawn', 'class_section_id' => $fixture['destination']]);
    }

    public function test_does_not_backdate_a_transfer_before_existing_audit_history(): void
    {
        $fixture = $this->createTransferFixture();
        $actor = $this->userWithPermission();
        $this->actingAs($actor, 'web');
        // Legacy data can have an audit date later than the incoming enrollment date.
        $previous = DB::table('student_enrollments')->insertGetId([
            'student_id' => $fixture['student'], 'academic_year_id' => $fixture['year'], 'grade_level_id' => $fixture['grade'],
            'class_section_id' => $fixture['destination'], 'enrollment_type' => 'regular', 'status' => 'transferred',
            'enrollment_date' => '2026-09-01', 'end_date' => '2026-12-01',
        ]);
        $audit = DB::table('student_section_transfers')->insertGetId([
            'student_id' => $fixture['student'], 'academic_year_id' => $fixture['year'],
            'from_enrollment_id' => $previous, 'to_enrollment_id' => $fixture['enrollment'],
            'from_class_section_id' => $fixture['destination'], 'to_class_section_id' => $fixture['origin'],
            'transfer_date' => '2026-12-01', 'transferred_by_user_id' => $actor->getKey(),
        ]);
        $history = DB::table('student_section_transfers')->find($audit);

        $this->postJson($this->path($fixture['year'], $fixture['enrollment']), $this->payload($fixture['destination']))->assertConflict()
            ->assertExactJson(['message' => 'The transfer conflicts with an existing enrollment or transfer.']);
        $this->assertEquals($history, DB::table('student_section_transfers')->find($audit));
        $this->assertDatabaseHas('student_enrollments', ['id' => $fixture['enrollment'], 'status' => 'active', 'end_date' => null]);
        $this->assertDatabaseCount('student_enrollments', 2);
        $this->assertDatabaseCount('student_section_transfers', 1);
    }

    public function test_rejects_locked_year_inactive_parents_and_ineligible_or_deleted_students(): void
    {
        $fixture = $this->createTransferFixture();
        $this->actingAs($this->userWithPermission(), 'web');
        $path = $this->path($fixture['year'], $fixture['enrollment']);
        $payload = $this->payload($fixture['destination']);
        $year = DB::table('academic_years')->where('id', $fixture['year']);
        $grade = DB::table('grade_levels')->where('id', $fixture['grade']);
        $stage = DB::table('educational_stages')->where('id', $fixture['stage']);
        $student = DB::table('students')->where('id', $fixture['student']);

        $year->update(['is_locked' => true]);
        $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => 'The academic year is locked.']);
        $year->update(['is_locked' => false]);
        $grade->update(['is_active' => false]);
        $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => 'The grade level is inactive.']);
        $grade->update(['is_active' => true]);
        $stage->update(['is_active' => false]);
        $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => 'The educational stage is not eligible for transfer.']);
        $stage->update(['is_active' => true]);
        $student->update(['status' => 'withdrawn']);
        $this->postJson($path, $payload)->assertConflict()->assertExactJson(['message' => 'The student is not eligible for transfer.']);
        $student->update(['deleted_at' => now()]);
        $this->postJson($path, $payload)->assertNotFound();
        $this->assertSourceUnchanged($fixture);
    }

    public function test_a_real_duplicate_audit_insert_rolls_back_the_entire_transfer_and_redacts_the_error(): void
    {
        config(['app.debug' => true]);
        $fixture = $this->createTransferFixture();
        $this->actingAs($this->userWithPermission(), 'web');
        $original = DB::table('student_enrollments')->find($fixture['enrollment']);
        Log::shouldReceive('error')->once()->with('Student enrollment request failed.', [
            'exception_type' => UniqueConstraintViolationException::class, 'sqlstate' => '23505',
        ]);
        $injected = false;
        $connection = DB::connection('pgsql');
        $connection->beforeExecuting(function (string $sql, array $bindings) use (&$injected, $fixture, $connection): void {
            if (! $injected && str_starts_with($sql, 'insert into "public"."student_section_transfers"')) {
                $injected = true;
                $this->assertDatabaseHas('student_enrollments', ['id' => $fixture['enrollment'], 'status' => 'transferred']);
                $this->assertDatabaseHas('student_enrollments', ['class_section_id' => $fixture['destination'], 'status' => 'active']);
                // Insert the same audit record first so the application's insert hits the actual unique constraint.
                $connection->selectFromWriteConnection($sql, $bindings);
            }
        });

        $this->postJson($this->path($fixture['year'], $fixture['enrollment']), $this->payload($fixture['destination']))->assertConflict()
            ->assertExactJson(['message' => 'The transfer conflicts with an existing enrollment or transfer.'])
            ->assertHeader('Cache-Control', self::PRIVATE_CACHE);
        $this->assertTrue($injected);
        $this->assertEquals($original, DB::table('student_enrollments')->find($fixture['enrollment']));
        $this->assertSourceUnchanged($fixture);
    }

    public function test_postgresql_nowait_table_contention_returns_a_private_conflict_without_writes(): void
    {
        config(['app.debug' => true]);
        $fixture = $this->createTransferFixture();
        $this->actingAs($this->userWithPermission(), 'web');
        Log::shouldReceive('error')->once()->with('Student enrollment request failed.', [
            'exception_type' => QueryException::class, 'sqlstate' => '55P03',
        ]);
        $name = 'transfer_table_contention';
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
            $other->statement('LOCK TABLE public.student_section_transfers IN SHARE MODE NOWAIT');

            $this->postJson($this->path($fixture['year'], $fixture['enrollment']), $this->payload($fixture['destination']))->assertConflict()
                ->assertExactJson(['message' => 'The enrollment conflicts with another change.'])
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
        $this->assertSourceUnchanged($fixture);
    }

    private function createTransferFixture(): array
    {
        $year = (string) DB::table('academic_years')->insertGetId([
            'name' => '2026/2027', 'start_date' => '2026-09-01', 'end_date' => '2027-06-30',
        ]);
        $stage = (string) DB::table('educational_stages')->insertGetId([
            'code' => 'primary', 'name_ar' => 'مرحلة اختبار', 'display_order' => 1,
        ]);
        $grade = (string) DB::table('grade_levels')->insertGetId([
            'educational_stage_id' => $stage, 'code' => 'G-1', 'name_ar' => 'صف اختبار', 'level_order' => 1,
        ]);
        $destination = $this->createSection($year, $grade);
        $origin = $this->createSection($year, $grade);
        $student = (string) DB::table('students')->insertGetId([
            'student_number' => (string) Str::uuid(), 'name_ar' => 'طالب اختبار', 'gender' => 'male',
        ]);
        $enrollment = $this->createEnrollment($year, $grade, $origin, $student, 'Original fixture notes');

        return compact('year', 'stage', 'grade', 'origin', 'destination', 'student', 'enrollment');
    }

    private function createSection(string $year, string $grade): string
    {
        return (string) DB::table('class_sections')->insertGetId([
            'academic_year_id' => $year, 'grade_level_id' => $grade, 'section_code' => (string) Str::uuid(), 'name_ar' => 'شعبة اختبار',
        ]);
    }

    private function createEnrollment(string $year, string $grade, string $section, string $student, ?string $notes = null): string
    {
        return (string) DB::table('student_enrollments')->insertGetId([
            'student_id' => $student, 'academic_year_id' => $year, 'grade_level_id' => $grade, 'class_section_id' => $section,
            'enrollment_date' => '2026-10-01', 'enrollment_type' => 'regular', 'notes' => $notes,
        ]);
    }

    private function assertSourceUnchanged(array $fixture, int $enrollmentCount = 1): void
    {
        $this->assertDatabaseHas('student_enrollments', [
            'id' => $fixture['enrollment'], 'class_section_id' => $fixture['origin'], 'status' => 'active', 'end_date' => null,
        ]);
        $this->assertDatabaseCount('student_enrollments', $enrollmentCount);
        $this->assertDatabaseCount('student_section_transfers', 0);
    }

    private function userWithPermission(string $permissionName = 'academic.enrollments.manage', ?string $roleName = null): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $role = Role::query()->forceCreate(['name' => $roleName ?? 'transfer-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $permission = Permission::query()->forceCreate(['name' => $permissionName, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']);
        $user->roles()->attach($role);
        $role->permissions()->attach($permission);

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

    private function path(string $year, string $enrollment): string
    {
        return '/api/academic/years/'.$year.'/enrollments/'.$enrollment.'/transfer';
    }

    private function payload(string|int $section, string $date = '2026-11-01'): array
    {
        return ['to_class_section_id' => $section, 'transfer_date' => $date];
    }
}
