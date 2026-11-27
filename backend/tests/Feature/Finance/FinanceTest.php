<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Models\Course;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class FinanceTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
    }

    private function enrollmentFor(Student $student, string $price = '300.00'): int
    {
        [, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher, ['course_id' => Course::factory()->create(['name' => 'Python Basics'])->id]);

        $enrollment = $this->enroll($student, $group);
        $enrollment->forceFill(['agreed_price' => $price])->save();

        return $enrollment->id;
    }

    public function test_billing_an_enrollment_and_voiding_it(): void
    {
        $student = Student::factory()->create();
        $enrollment = $this->enrollmentFor($student);
        $this->actingAs($this->admin, 'web');

        $invoice = $this->postJson('/api/invoices', ['enrollment_id' => $enrollment, 'due_date' => now()->addWeek()->toDateString()])
            ->assertCreated()
            ->assertJsonPath('data.status', 'issued')
            ->assertJsonPath('data.total_amount', '300.00')
            ->assertJsonPath('data.balance_due', '300.00')
            ->assertJsonPath('data.student_id', $student->id)
            ->json('data');
        $this->assertMatchesRegularExpression('/\AINV-\d{4}-\d{6}\z/', $invoice['invoice_number']);
        $this->assertStringStartsWith('Python Basics — ', $invoice['lines'][0]['description']);

        $this->postJson('/api/invoices', ['enrollment_id' => $enrollment])->assertConflict()->assertJsonPath('error_code', 'enrollment_already_invoiced');
        $this->postJson("/api/invoices/{$invoice['id']}/void", ['reason' => 'Billed the wrong price'])->assertOk()
            ->assertJsonPath('data.status', 'void')->assertJsonPath('data.balance_due', '0.00');
        $this->postJson("/api/invoices/{$invoice['id']}/void", ['reason' => 'Again'])->assertConflict()->assertJsonPath('error_code', 'invoice_not_voidable');
        $this->postJson('/api/invoices', ['enrollment_id' => $enrollment, 'lines' => [['description' => 'Discounted course', 'amount' => '250.00']]])
            ->assertCreated()->assertJsonPath('data.total_amount', '250.00');

        $this->assertSame(['debit', 'credit', 'debit'], LedgerEntry::query()->where('student_id', $student->id)->orderBy('id')->pluck('direction')->all());
    }

    public function test_a_payment_is_applied_automatically_to_the_oldest_invoices(): void
    {
        $student = Student::factory()->create();
        $this->actingAs($this->admin, 'web');
        $first = $this->postJson('/api/invoices', ['student_id' => $student->id, 'due_date' => '2026-12-01', 'lines' => [['description' => 'Course A', 'amount' => '100.00']]])->json('data.id');
        $second = $this->postJson('/api/invoices', ['student_id' => $student->id, 'due_date' => '2026-12-15', 'lines' => [['description' => 'Course B', 'amount' => '80.00'], ['description' => 'Books', 'amount' => '20.00']]])
            ->assertJsonPath('data.total_amount', '100.00')->json('data.id');

        $payment = $this->postJson('/api/payments', ['student_id' => $student->id, 'amount' => '150.00', 'method' => 'cash', 'auto_allocate' => true])
            ->assertCreated()->assertJsonPath('data.allocated_amount', '150.00')->assertJsonPath('data.unallocated_amount', '0.00')->json('data');
        $this->assertMatchesRegularExpression('/\ARCP-\d{4}-\d{6}\z/', $payment['receipt_number']);

        $this->getJson("/api/invoices/{$first}")->assertJsonPath('data.status', 'paid');
        $this->getJson("/api/invoices/{$second}")->assertJsonPath('data.status', 'partially_paid')->assertJsonPath('data.balance_due', '50.00');
        $this->postJson("/api/invoices/{$second}/void", ['reason' => 'Mistake'])->assertConflict()->assertJsonPath('error_code', 'invoice_not_voidable');

        $statement = $this->getJson("/api/students/{$student->id}/statement")->assertOk();
        $this->assertSame(['100.00', '200.00', '50.00'], array_column($statement->json('data'), 'running_balance'));
        $this->assertSame('50.00', $statement->json('meta.summary.balance'));
    }

    public function test_allocation_limits(): void
    {
        $student = Student::factory()->create();
        $other = Student::factory()->create();
        $this->actingAs($this->admin, 'web');
        $invoice = $this->postJson('/api/invoices', ['student_id' => $student->id, 'lines' => [['description' => 'Course', 'amount' => '100.00']]])->json('data.id');
        $foreign = $this->postJson('/api/invoices', ['student_id' => $other->id, 'lines' => [['description' => 'Course', 'amount' => '100.00']]])->json('data.id');
        $payment = $this->postJson('/api/payments', ['student_id' => $student->id, 'amount' => '120.00', 'method' => 'bank_transfer'])->assertCreated()->json('data.id');

        $this->postJson("/api/payments/{$payment}/allocate", ['allocations' => [['invoice_id' => $invoice, 'amount' => '130.00']]])
            ->assertConflict()->assertJsonPath('error_code', 'payment_over_allocation');
        $this->postJson("/api/payments/{$payment}/allocate", ['allocations' => [['invoice_id' => $invoice, 'amount' => '110.00']]])
            ->assertConflict()->assertJsonPath('error_code', 'invoice_over_allocation');
        $this->postJson("/api/payments/{$payment}/allocate", ['allocations' => [['invoice_id' => $foreign, 'amount' => '10.00']]])
            ->assertConflict()->assertJsonPath('error_code', 'allocation_target_invalid');
        $this->postJson("/api/payments/{$payment}/allocate", ['allocations' => [['invoice_id' => $invoice, 'amount' => '100.00']]])
            ->assertOk()->assertJsonPath('data.unallocated_amount', '20.00');
        $this->postJson("/api/payments/{$payment}/allocate", ['auto_allocate' => false])->assertUnprocessable()->assertJsonValidationErrors('allocations');
    }

    public function test_refunds_reopen_the_invoice_and_cannot_exceed_what_was_paid(): void
    {
        $student = Student::factory()->create();
        $this->actingAs($this->admin, 'web');
        $invoice = $this->postJson('/api/invoices', ['student_id' => $student->id, 'lines' => [['description' => 'Course', 'amount' => '100.00']]])->json('data.id');
        $payment = $this->postJson('/api/payments', ['student_id' => $student->id, 'amount' => '130.00', 'method' => 'card', 'allocations' => [['invoice_id' => $invoice, 'amount' => '100.00']]])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/payments/{$payment}/refund", ['amount' => '101.00', 'reason' => 'Course cancelled', 'invoice_id' => $invoice])
            ->assertConflict()->assertJsonPath('error_code', 'refund_exceeds_available');
        $this->postJson("/api/payments/{$payment}/refund", ['amount' => '40.00', 'reason' => 'Course cancelled', 'invoice_id' => $invoice])
            ->assertCreated()->assertJsonPath('data.refunded_amount', '40.00');
        $this->getJson("/api/invoices/{$invoice}")->assertJsonPath('data.status', 'partially_paid')->assertJsonPath('data.amount_paid', '60.00');
        $this->postJson("/api/payments/{$payment}/refund", ['amount' => '30.00', 'reason' => 'Overpaid'])->assertCreated()
            ->assertJsonPath('data.unallocated_amount', '0.00');
        $this->postJson("/api/payments/{$payment}/refund", ['amount' => '0.01', 'reason' => 'Overpaid'])->assertConflict()->assertJsonPath('error_code', 'refund_exceeds_available');

        $this->getJson("/api/students/{$student->id}/statement")->assertOk()->assertJsonPath('meta.summary.balance', '40.00');
    }

    public function test_students_see_only_their_own_money_and_teachers_none(): void
    {
        [$studentUser, $student] = $this->studentAccount();
        $other = Student::factory()->create();
        [$teacherUser] = $this->teacherAccount();
        $this->actingAs($this->admin, 'web');
        $own = $this->postJson('/api/invoices', ['student_id' => $student->id, 'lines' => [['description' => 'Course', 'amount' => '75.00']]])->json('data.id');
        $foreign = $this->postJson('/api/invoices', ['student_id' => $other->id, 'lines' => [['description' => 'Course', 'amount' => '75.00']]])->json('data.id');
        $this->postJson('/api/payments', ['student_id' => $student->id, 'amount' => '25.00', 'method' => 'cash', 'auto_allocate' => true])->assertCreated();

        $this->actingAs($studentUser, 'web')->getJson('/api/me/finance')->assertOk()
            ->assertJsonPath('data.summary.balance', '50.00')
            ->assertJsonPath('data.invoices.0.id', $own)
            ->assertJsonCount(1, 'data.payments');
        $this->getJson("/api/invoices/{$own}")->assertOk();
        $this->getJson("/api/invoices/{$foreign}")->assertNotFound();
        $this->getJson("/api/students/{$student->id}/statement")->assertOk();
        $this->getJson("/api/students/{$other->id}/statement")->assertNotFound();
        $this->getJson('/api/invoices')->assertForbidden();
        $this->postJson('/api/payments', ['student_id' => $student->id, 'amount' => '1.00', 'method' => 'cash'])->assertForbidden();

        foreach (['/api/invoices', '/api/payments', "/api/invoices/{$own}", '/api/me/finance', "/api/students/{$student->id}/statement"] as $uri) {
            $this->actingAs($teacherUser, 'web')->getJson($uri)->assertForbidden();
        }
    }

    public function test_today_is_the_institute_day_not_the_utc_day(): void
    {
        config(['institute.timezone' => 'Asia/Amman']);
        // 00:30 on 2 December in Amman is still 1 December in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 21:30:00', 'UTC'));
        $student = Student::factory()->create();
        $this->actingAs($this->admin(), 'web');

        $this->postJson('/api/payments', ['student_id' => $student->id, 'amount' => '10.00', 'method' => 'cash', 'paid_on' => '2026-12-02'])
            ->assertCreated()->assertJsonPath('data.paid_on', '2026-12-02');
        $this->postJson('/api/payments', ['student_id' => $student->id, 'amount' => '10.00', 'method' => 'cash'])
            ->assertCreated()->assertJsonPath('data.paid_on', '2026-12-02');
        $this->postJson('/api/payments', ['student_id' => $student->id, 'amount' => '10.00', 'method' => 'cash', 'paid_on' => '2026-12-03'])
            ->assertUnprocessable()->assertJsonValidationErrors('paid_on');
    }

    public function test_invoice_validation(): void
    {
        $this->actingAs($this->admin, 'web');
        $student = Student::factory()->create();

        $this->postJson('/api/invoices', ['notes' => 'Nothing to bill'])->assertUnprocessable()->assertJsonValidationErrors(['enrollment_id', 'student_id']);
        $this->postJson('/api/invoices', ['student_id' => $student->id])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->postJson('/api/invoices', ['student_id' => $student->id, 'lines' => [['description' => 'X', 'amount' => 10]]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.amount');
        $this->assertSame(0, Invoice::query()->where('student_id', $student->id)->count());
    }
}
