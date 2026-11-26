<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\Conversation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DemoInstituteSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

final class DemoInstituteSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_demo_institute_is_complete_consistent_and_seeded_once(): void
    {
        config(['institute.demo.password' => 'demo-password-for-tests']);
        $before = ['users' => User::query()->count(), 'courses' => Course::query()->count(), 'invoices' => Invoice::query()->count()];

        $this->seed(DemoInstituteSeeder::class);

        $this->assertSame($before['users'] + 12, User::query()->count());
        $this->assertSame($before['courses'] + 4, Course::query()->count());
        $demoGroups = Group::query()->whereIn('course_id', Course::query()->whereIn('code', ['ENG-B1', 'PY-101', 'MATH-ALG', 'DES-01'])->select('id'))->get();
        $this->assertCount(4, $demoGroups);
        $this->assertSame(4, Conversation::query()->whereIn('group_id', $demoGroups->pluck('id'))->count());
        $this->assertSame(1, Enrollment::query()->whereIn('group_id', $demoGroups->pluck('id'))->where('status', 'withdrawn')->count());
        $this->assertSame($before['invoices'] + 14, Invoice::query()->count());
        $this->assertGreaterThan(0, Payment::query()->count());
        $this->assertSame(12, Student::query()->where('student_number', 'like', 'ST-2026-%')->count());

        // The ledger balances to what the invoices still have due.
        $students = Student::query()->where('student_number', 'like', 'ST-2026-%')->pluck('id');
        $ledger = (float) LedgerEntry::query()->whereIn('student_id', $students)->selectRaw("sum(CASE direction WHEN 'debit' THEN amount ELSE -amount END) AS balance")->value('balance');
        $due = (float) Invoice::query()->whereIn('student_id', $students)->where('status', '<>', 'void')->selectRaw('sum(total_amount - invoice_net_paid(id)) AS due')->value('due');
        $this->assertEqualsWithDelta($due, $ledger, 0.001);

        $this->postJson('/api/auth/login', ['email' => DemoInstituteSeeder::ADMIN_EMAIL, 'password' => 'demo-password-for-tests'])
            ->assertOk()->assertJsonPath('data.roles', ['institute_admin']);
        $this->postJson('/api/auth/logout');
        $this->postJson('/api/auth/login', ['email' => 'student1@demo-institute.test', 'password' => 'demo-password-for-tests'])
            ->assertOk()->assertJsonPath('data.roles', ['student']);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.perspective', 'student');
        $this->getJson('/api/conversations')->assertOk()->assertJsonCount(3, 'data');

        $this->seed(DemoInstituteSeeder::class);
        $this->assertSame($before['users'] + 12, User::query()->count());
    }

    public function test_it_refuses_to_run_outside_the_demo_environments(): void
    {
        config(['institute.demo.environments' => ['local']]);

        $this->expectException(RuntimeException::class);
        $this->seed(DemoInstituteSeeder::class);
    }
}
