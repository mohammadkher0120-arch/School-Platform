<?php

namespace Tests\Feature;

use App\Services\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class AuditLogTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const AGENT = 'AuditTest/1.0';

    public function test_a_created_record_is_attributed_to_the_acting_user_and_request(): void
    {
        $user = $this->userWithPermissions('finance.fees.manage');
        $this->actingAs($user, 'web');

        $id = $this->withHeader('User-Agent', self::AGENT)->postJson('/api/finance/fee-categories', ['code' => 'AUD', 'name_ar' => 'رسوم'])->assertCreated()->json('data.id');

        $entry = DB::table('audit_logs')->where('auditable_type', 'fee_categories')->where('auditable_id', (string) $id)->sole();
        $this->assertSame('fee_categories.created', $entry->action);
        $this->assertSame($user->id, (int) $entry->actor_user_id);
        $this->assertSame('POST api/finance/fee-categories', $entry->request);
        $this->assertSame(self::AGENT, $entry->user_agent);
        $this->assertSame('127.0.0.1', $entry->ip_address);
        $this->assertNull($entry->old_values);
        $this->assertSame('AUD', json_decode($entry->new_values, true)['code']);
        $this->assertArrayNotHasKey('updated_at', json_decode($entry->new_values, true));
    }

    public function test_an_update_records_only_the_columns_that_changed(): void
    {
        $this->actingAs($this->userWithPermissions('finance.fees.manage'), 'web');
        $id = $this->postJson('/api/finance/fee-categories', ['code' => 'AUD', 'name_ar' => 'رسوم'])->assertCreated()->json('data.id');

        $this->patchJson("/api/finance/fee-categories/$id", ['is_active' => false])->assertOk();

        $entry = DB::table('audit_logs')->where('action', 'fee_categories.updated')->where('auditable_id', (string) $id)->sole();
        $this->assertSame(['is_active' => true], json_decode($entry->old_values, true));
        $this->assertSame(['is_active' => false], json_decode($entry->new_values, true));
    }

    public function test_an_unchanged_update_writes_nothing(): void
    {
        $this->actingAs($this->userWithPermissions('finance.fees.manage'), 'web');
        $id = $this->postJson('/api/finance/fee-categories', ['code' => 'AUD', 'name_ar' => 'رسوم'])->assertCreated()->json('data.id');
        $before = DB::table('audit_logs')->count();

        DB::table('fee_categories')->where('id', $id)->update(['updated_at' => now()->addMinute()]);

        $this->assertSame($before, DB::table('audit_logs')->count());
    }

    public function test_academic_locks_are_recorded(): void
    {
        $this->actingAs($this->userWithPermissions('academic.calendar.lock'), 'web');
        $year = $this->createAcademicYear();

        $this->putJson("/api/academic/years/$year/lock", ['is_locked' => true])->assertOk();

        $entry = DB::table('audit_logs')->where('action', 'academic_years.updated')->where('auditable_id', (string) $year)->sole();
        $this->assertSame(['is_locked' => false], json_decode($entry->old_values, true));
        $this->assertSame(['is_locked' => true], json_decode($entry->new_values, true));
        $this->assertSame('PUT api/academic/years/{id}/lock', $entry->request);
    }

    public function test_passwords_never_reach_the_log(): void
    {
        $this->actingAs($this->userWithPermissions('admin.users.manage'), 'web');

        $id = $this->postJson('/api/admin/users', ['name' => 'مستخدم', 'email' => 'audit-user@example.test', 'password' => 'a-long-fixture-password-1'])->assertCreated()->json('data.id');

        $entry = DB::table('audit_logs')->where('action', 'users.created')->where('auditable_id', (string) $id)->sole();
        $values = json_decode($entry->new_values, true);
        $this->assertSame('audit-user@example.test', $values['email']);
        $this->assertArrayNotHasKey('password', $values);
        $this->assertArrayNotHasKey('remember_token', $values);
        $this->assertStringNotContainsString('a-long-fixture-password-1', $entry->new_values);

        DB::table('users')->where('id', $id)->update(['password' => 'changed-hash', 'remember_token' => 'x']);
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'users.updated')->where('auditable_id', (string) $id)->count());
    }

    public function test_role_assignments_are_recorded(): void
    {
        $this->actingAs($this->userWithPermissions('admin.users.manage'), 'web');
        $target = $this->userWithPermissions();
        $role = DB::table('roles')->insertGetId(['name' => 'audit-role', 'display_name_ar' => 'دور', 'created_at' => now(), 'updated_at' => now()]);

        $this->putJson("/api/admin/users/{$target->id}/roles", ['roles' => ['audit-role']])->assertOk();

        $entry = DB::table('audit_logs')->where('action', 'role_user.created')->get()->first(fn (object $row): bool => json_decode($row->new_values, true)['role_id'] === $role);
        $this->assertNotNull($entry);
        $this->assertSame($target->id, json_decode($entry->new_values, true)['user_id']);
    }

    public function test_a_rejected_request_leaves_no_trace(): void
    {
        $this->actingAs($this->userWithPermissions('finance.fees.manage'), 'web');
        $this->postJson('/api/finance/fee-categories', ['code' => 'AUD', 'name_ar' => 'رسوم'])->assertCreated();
        $before = DB::table('audit_logs')->count();

        $this->postJson('/api/finance/fee-categories', ['code' => 'AUD', 'name_ar' => 'مكرر'])->assertConflict();

        $this->assertSame($before, DB::table('audit_logs')->count());
    }

    public function test_the_context_does_not_outlive_the_request(): void
    {
        $this->actingAs($this->userWithPermissions('finance.fees.manage'), 'web');
        $this->postJson('/api/finance/fee-categories', ['code' => 'AUD', 'name_ar' => 'رسوم'])->assertCreated();

        $this->assertSame('', DB::selectOne("select current_setting('app.audit_context', true) as value")->value);
        DB::table('fee_categories')->insert(['code' => 'CLI', 'name_ar' => 'من الطرفية']);
        $entry = DB::table('audit_logs')->where('action', 'fee_categories.created')->orderByDesc('id')->first();
        $this->assertNull($entry->actor_user_id);
        $this->assertNull($entry->request);
    }

    public function test_the_log_is_append_only(): void
    {
        $this->actingAs($this->userWithPermissions('finance.fees.manage'), 'web');
        $this->postJson('/api/finance/fee-categories', ['code' => 'AUD', 'name_ar' => 'رسوم'])->assertCreated();

        foreach (['UPDATE public.audit_logs SET action = \'x\'', 'DELETE FROM public.audit_logs', 'TRUNCATE public.audit_logs'] as $statement) {
            DB::statement('SAVEPOINT guard');
            try {
                DB::statement($statement);
                $this->fail("$statement was not rejected.");
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->errorInfo[0]);
                $this->assertStringContainsString('Audit logs cannot be changed or removed.', $exception->getMessage());
            }
            DB::statement('ROLLBACK TO SAVEPOINT guard');
        }
        $this->assertGreaterThan(0, DB::table('audit_logs')->count());
    }

    public function test_the_logger_records_events_and_redacts_secrets(): void
    {
        $user = $this->userWithPermissions();
        $this->actingAs($user, 'web');

        app(AuditLogger::class)->record('report.exported', 'report', 'invoices', null, ['rows' => 3, 'api_token' => 'abc', 'nested' => ['Password' => 'p']]);

        $entry = DB::table('audit_logs')->where('action', 'report.exported')->sole();
        $this->assertSame('invoices', $entry->auditable_id);
        $this->assertEquals(['rows' => 3, 'api_token' => '[redacted]', 'nested' => ['Password' => '[redacted]']], json_decode($entry->new_values, true));
    }

    public function test_the_query_endpoint_requires_the_permission(): void
    {
        $this->getJson('/api/admin/audit-logs')->assertUnauthorized();
        $this->actingAs($this->userWithPermissions('admin.users.view'), 'web');
        $this->getJson('/api/admin/audit-logs')->assertForbidden();
    }

    public function test_the_query_endpoint_lists_newest_first_filters_and_pages(): void
    {
        $admin = $this->userWithPermissions('finance.fees.manage', 'admin.audit_logs.view');
        $this->actingAs($admin, 'web');
        $codes = [];
        foreach (range(1, 3) as $number) {
            $codes[] = $this->postJson('/api/finance/fee-categories', ['code' => "C$number", 'name_ar' => 'رسوم'])->assertCreated()->json('data.id');
        }
        for ($number = 4; $number <= 55; $number++) {
            app(AuditLogger::class)->record('bulk.event', 'bulk', (string) $number);
        }

        $first = $this->getJson('/api/admin/audit-logs?auditable_type=bulk')->assertOk();
        $this->assertCount(50, $first->json('data'));
        $this->assertSame('55', $first->json('data.0.auditable_id'));
        $second = $this->getJson('/api/admin/audit-logs?auditable_type=bulk&after_id='.$first->json('meta.next_after_id'))->assertOk();
        $this->assertCount(2, $second->json('data'));
        $this->assertNull($second->json('meta.next_after_id'));

        $mine = $this->getJson("/api/admin/audit-logs?auditable_type=fee_categories&actor_user_id={$admin->id}&action=fee_categories.created")->assertOk();
        $this->assertSame(array_map('strval', array_reverse($codes)), array_column($mine->json('data'), 'auditable_id'));
        $this->assertSame('POST api/finance/fee-categories', $mine->json('data.0.request'));

        $this->getJson('/api/admin/audit-logs?from='.now()->toDateString().'&to='.now()->toDateString().'&auditable_type=bulk')->assertOk()->assertJsonCount(50, 'data');
        $this->getJson('/api/admin/audit-logs?to=2000-01-01')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/admin/audit-logs?unknown=1')->assertUnprocessable();
        $this->getJson('/api/admin/audit-logs?actor_user_id=abc')->assertUnprocessable();
    }
}
