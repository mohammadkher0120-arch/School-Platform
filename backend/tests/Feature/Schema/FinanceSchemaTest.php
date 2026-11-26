<?php

declare(strict_types=1);

namespace Tests\Feature\Schema;

use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssertsSqlState;
use Tests\TestCase;

/**
 * The money rules hold even for writes that bypass the application.
 */
final class FinanceSchemaTest extends TestCase
{
    use AssertsSqlState, DatabaseTransactions;

    private int $userId;

    private int $studentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->userId = User::factory()->create()->id;
        $this->studentId = Student::factory()->create()->id;
    }

    private function invoice(string $total): int
    {
        $id = (int) DB::table('invoices')->insertGetId(['student_id' => $this->studentId, 'total_amount' => $total, 'created_by' => $this->userId]);
        DB::table('invoice_lines')->insert(['invoice_id' => $id, 'description' => 'Line', 'amount' => $total]);

        return $id;
    }

    private function payment(string $amount): int
    {
        return (int) DB::table('payments')->insertGetId(['student_id' => $this->studentId, 'amount' => $amount, 'method' => 'cash', 'received_by' => $this->userId]);
    }

    public function test_documents_and_the_ledger_are_append_only(): void
    {
        $invoice = $this->invoice('50.00');
        $payment = $this->payment('20.00');

        $this->assertSqlState('23000', fn () => DB::table('ledger_entries')->where('student_id', $this->studentId)->delete(), 'cannot be changed');
        $this->assertSqlState('23000', fn () => DB::table('payments')->where('id', $payment)->update(['amount' => 1]), 'cannot be changed');
        $this->assertSqlState('23000', fn () => DB::table('invoices')->where('id', $invoice)->update(['total_amount' => 10]), 'cannot be changed');
        $this->assertSqlState('23000', fn () => DB::table('invoices')->where('id', $invoice)->update(['status' => 'paid']), 'cannot be changed');
        $this->assertSqlState('23000', fn () => DB::table('invoices')->where('id', $invoice)->delete(), 'cannot be changed');
    }

    public function test_allocations_are_bounded_and_drive_the_status(): void
    {
        $invoice = $this->invoice('50.00');
        $payment = $this->payment('80.00');
        $row = ['payment_id' => $payment, 'invoice_id' => $invoice, 'created_by' => $this->userId];

        $this->assertSqlState('23514', fn () => DB::table('payment_allocations')->insert($row + ['amount' => '60.00']), 'exceeds the amount due on the invoice');
        DB::table('payment_allocations')->insert($row + ['amount' => '30.00']);
        $this->assertSame('partially_paid', DB::table('invoices')->where('id', $invoice)->value('status'));
        DB::table('payment_allocations')->insert($row + ['amount' => '20.00']);
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice)->value('status'));
        $this->assertSqlState('23514', fn () => DB::table('payment_allocations')->insert(['invoice_id' => $this->invoice('100.00'), 'amount' => '40.00'] + $row), 'exceeds the unallocated amount of the payment');
        $this->assertSqlState('23514', fn () => DB::table('invoices')->where('id', $invoice)->update(['status' => 'void', 'voided_at' => now(), 'voided_by' => $this->userId, 'void_reason' => 'x']), 'cannot be voided');
    }

    public function test_invoice_lines_must_match_the_total_at_commit(): void
    {
        $this->assertSqlState('23514', function (): void {
            $id = DB::table('invoices')->insertGetId(['student_id' => $this->studentId, 'total_amount' => '40.00', 'created_by' => $this->userId]);
            DB::table('invoice_lines')->insert(['invoice_id' => $id, 'description' => 'Half', 'amount' => '20.00']);
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        }, 'must add up to the invoice total');

        $existing = $this->invoice('10.00');
        $this->assertSqlState('23514', function () use ($existing): void {
            DB::table('invoice_lines')->insert(['invoice_id' => $existing, 'description' => 'Sneaked in', 'amount' => '5.00']);
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        }, 'must add up to the invoice total');
    }

    public function test_an_invoice_enrollment_must_belong_to_the_student(): void
    {
        $enrollment = Enrollment::factory()->create();

        $this->assertSqlState('23514', fn () => DB::table('invoices')->insert([
            'student_id' => $this->studentId, 'enrollment_id' => $enrollment->id, 'total_amount' => '1.00', 'created_by' => $this->userId,
        ]), 'belongs to another student');
    }
}
