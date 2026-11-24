<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class FinanceTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const ALL = [
        'finance.fees.view', 'finance.fees.manage', 'finance.discounts.view', 'finance.discounts.manage', 'finance.invoices.view',
        'finance.invoices.manage', 'finance.payments.view', 'finance.payments.manage', 'finance.refunds.manage', 'finance.accounts.view',
    ];

    public function test_fee_catalogs_are_managed_and_validated(): void
    {
        $w = $this->world(withFees: false);
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');

        $category = $this->postJson('/api/finance/fee-categories', ['code' => 'TUI', 'name_ar' => 'رسوم دراسية'])->assertCreated()->json('data.id');
        $this->postJson('/api/finance/fee-categories', ['code' => 'TUI', 'name_ar' => 'مكرر'])->assertConflict()->assertExactJson(['message' => 'A fee category with that code already exists.']);
        $this->patchJson("/api/finance/fee-categories/$category", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

        $path = "/api/finance/years/{$w['year']}/fee-structures";
        $this->postJson($path, ['grade_level_id' => $w['grade'], 'fee_category_id' => (int) $category, 'amount' => '500'])->assertConflict()
            ->assertExactJson(['message' => 'The fee category is inactive or does not exist.']);
        $this->patchJson("/api/finance/fee-categories/$category", ['is_active' => true])->assertOk();
        $structure = $this->postJson($path, ['grade_level_id' => $w['grade'], 'fee_category_id' => (int) $category, 'amount' => '1200.5'])->assertCreated()
            ->assertJsonPath('data.amount', '1200.50')->assertJsonPath('data.is_mandatory', true)->json('data.id');
        $this->postJson($path, ['grade_level_id' => $w['grade'], 'fee_category_id' => (int) $category, 'amount' => '1'])->assertConflict()
            ->assertExactJson(['message' => 'That fee already exists for this grade and academic year.']);
        $this->patchJson("$path/$structure", ['amount' => '1300'])->assertOk()->assertJsonPath('data.amount', '1300.00');
        $this->getJson("$path?grade_level_id={$w['grade']}")->assertOk()->assertJsonCount(1, 'data');
        foreach (['-5', '10.001', '1e3', 'abc', '', '1234567890123.00'] as $bad) {
            $this->patchJson("$path/$structure", ['amount' => $bad])->assertUnprocessable();
        }

        $this->postJson('/api/finance/discounts', ['code' => 'PCT', 'name_ar' => 'خصم', 'kind' => 'percentage', 'value' => '150'])->assertUnprocessable();
        $this->postJson('/api/finance/discounts', ['code' => 'PCT', 'name_ar' => 'خصم', 'kind' => 'percentage', 'value' => '0'])->assertUnprocessable();
        $discount = $this->postJson('/api/finance/discounts', ['code' => 'PCT', 'name_ar' => 'خصم', 'kind' => 'percentage', 'value' => '10', 'is_scholarship' => true])->assertCreated()->json('data.id');
        $this->patchJson("/api/finance/discounts/$discount", ['value' => '120'])->assertUnprocessable();
        $this->patchJson("/api/finance/discounts/$discount", ['kind' => 'fixed'])->assertUnprocessable();
        $this->getJson('/api/finance/discounts?is_scholarship=true')->assertOk()->assertJsonCount(1, 'data');

        DB::table('academic_years')->where('id', $w['year'])->update(['is_locked' => true]);
        $this->postJson($path, ['grade_level_id' => $w['grade'], 'fee_category_id' => (int) $category, 'amount' => '1'])->assertConflict()->assertExactJson(['message' => 'The academic year is locked.']);
    }

    public function test_an_invoice_applies_optional_fees_and_discounts_with_exact_decimals(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        // Tuition 1000.00 and books 150.50 are mandatory, the bus 200.00 is optional and costs 199.99 for this student.
        $this->postJson("/api/finance/years/{$w['year']}/students/{$w['student']}/fee-assignments", ['fee_structure_id' => $w['structures']['bus'], 'amount_override' => '199.99'])->assertCreated();
        $percentage = $this->discount('PCT', 'percentage', '12.5');
        $fixed = $this->discount('FIX', 'fixed', '60');
        $this->postJson("/api/finance/years/{$w['year']}/students/{$w['student']}/discounts", ['discount_id' => $percentage, 'fee_category_id' => $w['categories']['tuition']])->assertCreated();
        $this->postJson("/api/finance/years/{$w['year']}/students/{$w['student']}/discounts", ['discount_id' => $fixed])->assertCreated();
        $this->postJson("/api/finance/years/{$w['year']}/students/{$w['student']}/discounts", ['discount_id' => $fixed])->assertConflict()->assertExactJson(['message' => 'The student already has that discount.']);

        $report = $this->postJson("/api/finance/years/{$w['year']}/invoices/generate", ['student_id' => $w['student'], 'due_date' => '2027-06-01', 'issue_date' => '2026-09-01'])
            ->assertCreated()->assertJsonPath('data.created', 1)->json('data');
        $invoice = $this->getJson('/api/finance/invoices/'.$report['invoice_ids'][0])->assertOk()->json('data');

        // Tuition: 12.5% of 1000.00 = 125.00, then the fixed 60.00 comes off the remaining first line. Books keep 150.50, bus 199.99.
        $lines = collect($invoice['lines'])->keyBy('fee_category_id');
        $this->assertSame(['1000.00', '185.00', '815.00'], [$lines[(string) $w['categories']['tuition']]['amount'], $lines[(string) $w['categories']['tuition']]['discount_amount'], $lines[(string) $w['categories']['tuition']]['line_total']]);
        $this->assertSame(['150.50', '0.00', '150.50'], [$lines[(string) $w['categories']['books']]['amount'], $lines[(string) $w['categories']['books']]['discount_amount'], $lines[(string) $w['categories']['books']]['line_total']]);
        $this->assertSame('199.99', $lines[(string) $w['categories']['bus']]['line_total']);
        $this->assertSame(['1350.49', '185.00', '1165.49'], [$invoice['subtotal'], $invoice['discount_total'], $invoice['total']]);
        $this->assertSame(['0.00', '1165.49', 'unpaid', 'USD'], [$invoice['amount_paid'], $invoice['amount_due'], $invoice['payment_status'], $invoice['currency_code']]);
        $this->assertMatchesRegularExpression('/\AINV-\d{4}-\d{6}\z/', $invoice['invoice_number']);
        $this->assertSame(2, count($lines[(string) $w['categories']['tuition']]['discount_details']));

        // The ledger entry was written by the database, and the lines add up when the transaction commits.
        $this->assertDatabaseHas('ledger_entries', ['student_id' => $w['student'], 'entry_type' => 'invoice', 'direction' => 'debit', 'amount' => '1165.49', 'currency_code' => 'USD']);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_discounts_never_push_a_line_below_zero_and_repeats_are_idempotent(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $this->postJson("/api/finance/years/{$w['year']}/students/{$w['student']}/discounts", ['discount_id' => $this->discount('FULL', 'percentage', '100')])->assertCreated();
        $this->postJson("/api/finance/years/{$w['year']}/students/{$w['student']}/discounts", ['discount_id' => $this->discount('BIG', 'fixed', '5000')])->assertCreated();
        $path = "/api/finance/years/{$w['year']}/invoices/generate";
        $body = ['student_id' => $w['student'], 'due_date' => '2027-06-01'];

        $id = $this->postJson($path, $body)->assertCreated()->json('data.invoice_ids.0');
        $this->getJson("/api/finance/invoices/$id")->assertJsonPath('data.total', '0.00')->assertJsonPath('data.payment_status', 'paid');
        $this->assertDatabaseMissing('ledger_entries', ['invoice_id' => $id]);
        $this->postJson($path, $body)->assertOk()->assertJsonPath('data.created', 0)->assertJsonPath('data.exists', 1);
        $this->postJson($path, [...$body, 'fee_period' => 'term-2'])->assertCreated();
        $this->assertSame(2, DB::table('invoices')->count());
    }

    public function test_bulk_generation_reports_each_outcome(): void
    {
        $w = $this->world();
        $second = $this->createStudent();
        $this->createEnrollment($second, $w['year'], $w['grade'], $w['section']);
        $otherGrade = $this->createGradeLevel($this->createEducationalStage());
        $noFees = $this->createClassSection($w['year'], $otherGrade);
        $this->createEnrollment($this->createStudent(), $w['year'], $otherGrade, $noFees);
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $path = "/api/finance/years/{$w['year']}/invoices/generate";

        $this->postJson($path, ['class_section_id' => $w['section'], 'due_date' => '2027-06-01'])->assertCreated()->assertJsonPath('data.created', 2)->assertJsonCount(2, 'data.invoice_ids');
        $this->postJson($path, ['class_section_id' => $w['section'], 'due_date' => '2027-06-01'])->assertOk()->assertJsonPath('data.exists', 2)->assertJsonPath('data.created', 0);
        $this->postJson($path, ['class_section_id' => $noFees, 'due_date' => '2027-06-01'])->assertOk()->assertJsonPath('data.no_fees', 1);
        $this->postJson($path, ['student_id' => $this->createStudent(), 'due_date' => '2027-06-01'])->assertOk()->assertJsonPath('data.no_enrollment', 1);
        $this->postJson($path, ['grade_level_id' => $w['grade'], 'due_date' => '2027-06-01', 'fee_period' => 'month-10'])->assertCreated()->assertJsonPath('data.created', 2);

        foreach ([[], ['student_id' => $w['student']], ['student_id' => 1, 'grade_level_id' => 1, 'due_date' => '2027-06-01'], ['student_id' => 1, 'due_date' => '2026-02-30'],
            ['student_id' => 1, 'due_date' => '2026-09-01', 'issue_date' => '2026-10-01'], ['student_id' => 1, 'due_date' => '2027-06-01', 'fee_period' => 'bad period!']] as $bad) {
            $this->postJson($path, $bad)->assertUnprocessable();
        }
        $this->postJson("/api/finance/years/{$w['year']}/invoices/generate", ['class_section_id' => 9999999, 'due_date' => '2027-06-01'])->assertNotFound();
    }

    public function test_generation_needs_a_school_currency_and_an_open_year(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $body = ['student_id' => $w['student'], 'due_date' => '2027-06-01'];
        $path = "/api/finance/years/{$w['year']}/invoices/generate";

        DB::table('school_profile')->update(['currency_code' => null]);
        $this->postJson($path, $body)->assertConflict()->assertExactJson(['message' => 'Set the school currency before issuing invoices.']);
        DB::table('school_profile')->update(['currency_code' => 'USD']);
        DB::table('academic_years')->where('id', $w['year'])->update(['is_locked' => true]);
        $this->postJson($path, $body)->assertConflict()->assertExactJson(['message' => 'The academic year is locked.']);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_payments_are_applied_oldest_invoice_first_and_credit_is_kept(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $first = $this->invoice($w, 'p1', '2027-06-01');
        $second = $this->invoice($w, 'p2', '2027-05-15');
        $first = $this->getJson("/api/finance/invoices/$first")->json('data');
        $second = $this->getJson("/api/finance/invoices/$second")->json('data');
        $this->assertSame('1150.50', $first['total']);

        // 1500.00 settles the invoice due first (2027-05-15), then covers 349.50 of the next one.
        $payment = $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '1500', 'method' => 'cash', 'payer_name' => 'الأب', 'paid_on' => '2026-09-10'])
            ->assertCreated()->assertJsonPath('data.unapplied_amount', '0.00')->json('data');
        $this->assertMatchesRegularExpression('/\ARCP-\d{4}-\d{6}\z/', $payment['receipt_number']);
        $this->assertSame([(string) $second['id'], (string) $first['id']], array_column($payment['allocations'], 'invoice_id'));
        $this->assertSame(['1150.50', '349.50'], array_column($payment['allocations'], 'amount'));

        $this->getJson("/api/finance/invoices/{$second['id']}")->assertJsonPath('data.payment_status', 'paid')->assertJsonPath('data.amount_due', '0.00');
        $this->getJson("/api/finance/invoices/{$first['id']}")->assertJsonPath('data.payment_status', 'partial')->assertJsonPath('data.amount_paid', '349.50')->assertJsonPath('data.amount_due', '801.00');
        $this->getJson('/api/finance/invoices?payment_status=partial')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/finance/invoices?payment_status=paid')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/finance/invoices?payment_status=unpaid')->assertOk()->assertJsonCount(0, 'data');

        // An overpayment leaves credit that can still be applied later.
        $extra = $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '1000', 'method' => 'bank_transfer', 'reference' => 'TR-1', 'allocate' => 'none'])
            ->assertCreated()->assertJsonPath('data.unapplied_amount', '1000.00')->json('data.id');
        $this->postJson("/api/finance/payments/$extra/allocations", [])->assertOk()->assertJsonPath('data.unapplied_amount', '199.00')->assertJsonCount(1, 'data.allocations');
        // With no invoice left to settle the rest simply stays on the account.
        $this->postJson("/api/finance/payments/$extra/allocations", [])->assertOk()->assertJsonPath('data.unapplied_amount', '199.00')->assertJsonCount(1, 'data.allocations');
        $this->getJson("/api/finance/invoices/{$first['id']}")->assertJsonPath('data.payment_status', 'paid');

        $this->getJson("/api/finance/students/{$w['student']}/balance")->assertOk()->assertJsonPath('data.balance', '-199.00')->assertJsonPath('data.outstanding', '0.00')
            ->assertJsonPath('data.unapplied_credit', '199.00')->assertJsonPath('data.currency_code', 'USD');
    }

    public function test_explicit_allocations_are_checked_against_what_is_due(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $invoice = $this->invoice($w, 'p1', '2027-06-01');
        $foreign = $this->invoice($this->world(), 'p1', '2027-06-01');
        $body = ['student_id' => $w['student'], 'amount' => '500', 'method' => 'cash'];

        $this->postJson('/api/finance/payments', [...$body, 'allocations' => [['invoice_id' => (int) $invoice, 'amount' => '1150.51']]])->assertUnprocessable()->assertJsonValidationErrors('allocations.0.amount');
        $this->postJson('/api/finance/payments', [...$body, 'allocations' => [['invoice_id' => (int) $foreign, 'amount' => '100']]])->assertUnprocessable()->assertJsonValidationErrors('allocations.0.invoice_id');
        $this->postJson('/api/finance/payments', [...$body, 'allocations' => [['invoice_id' => (int) $invoice, 'amount' => '600']]])->assertUnprocessable()->assertJsonValidationErrors('allocations');
        $this->postJson('/api/finance/payments', [...$body, 'allocations' => [['invoice_id' => (int) $invoice, 'amount' => '100'], ['invoice_id' => (int) $invoice, 'amount' => '50']]])->assertUnprocessable();
        $this->postJson('/api/finance/payments', [...$body, 'allocate' => 'auto', 'allocations' => []])->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_allocations', 0);

        $this->postJson('/api/finance/payments', [...$body, 'allocations' => [['invoice_id' => (int) $invoice, 'amount' => '500']]])->assertCreated()->assertJsonPath('data.allocations.0.amount', '500.00');
        foreach ([['amount' => '0'], ['amount' => '-1'], ['amount' => '1.005'], ['method' => 'barter'], ['student_id' => 'x'], ['paid_on' => '2099-01-01'], ['extra' => 1]] as $bad) {
            $this->postJson('/api/finance/payments', [...$body, ...$bad])->assertUnprocessable();
        }
        $this->postJson('/api/finance/payments', [...$body, 'student_id' => 9999999])->assertNotFound();
    }

    public function test_refunds_reverse_applied_and_unapplied_money_within_limits(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $invoice = $this->invoice($w, 'p1', '2027-06-01');
        $payment = $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '1300', 'method' => 'card'])->assertCreated()->json('data.id');
        $refunds = "/api/finance/payments/$payment/refunds";

        $this->postJson($refunds, ['amount' => '149.51', 'reason' => 'overpaid'])->assertConflict()->assertExactJson(['message' => 'The refund exceeds the unallocated amount of the payment.']);
        $this->postJson($refunds, ['amount' => '149.50', 'reason' => 'overpaid'])->assertCreated()->assertJsonPath('data.unapplied_amount', '0.00')->assertJsonPath('data.refunds.0.invoice_id', null);
        $this->postJson($refunds, ['invoice_id' => (int) $invoice, 'amount' => '1150.51', 'reason' => 'too much'])->assertConflict()->assertExactJson(['message' => 'The refund exceeds the amount applied to the invoice.']);
        $this->postJson($refunds, ['invoice_id' => 9999999, 'amount' => '10', 'reason' => 'wrong invoice'])->assertConflict()->assertExactJson(['message' => 'The payment was not applied to that invoice.']);
        $this->postJson($refunds, ['invoice_id' => (int) $invoice, 'amount' => '400.25', 'reason' => 'withdrawn student'])->assertCreated();
        $this->getJson("/api/finance/invoices/$invoice")->assertJsonPath('data.amount_paid', '750.25')->assertJsonPath('data.amount_due', '400.25')->assertJsonPath('data.payment_status', 'partial');
        $this->postJson($refunds, ['amount' => '1', 'reason' => 'x'])->assertUnprocessable();

        // 1300 received, 149.50 + 400.25 refunded: the account owes 1150.50 - 750.25.
        $this->getJson("/api/finance/students/{$w['student']}/balance")->assertJsonPath('data.balance', '400.25');
    }

    public function test_an_invoice_with_payments_cannot_be_voided_but_an_unpaid_one_can(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $paid = $this->invoice($w, 'p1', '2027-06-01');
        $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '10', 'method' => 'cash'])->assertCreated();

        $this->postJson("/api/finance/invoices/$paid/void", ['reason' => 'mistake'])->assertConflict()
            ->assertExactJson(['message' => 'An invoice with payments applied cannot be voided. Refund the payments first.']);
        $payment = DB::table('payments')->value('id');
        $this->postJson("/api/finance/payments/$payment/refunds", ['invoice_id' => (int) $paid, 'amount' => '10', 'reason' => 'cancelled'])->assertCreated();
        $this->postJson("/api/finance/invoices/$paid/void", ['reason' => 'mistake'])->assertOk()->assertJsonPath('data.status', 'void')->assertJsonPath('data.amount_due', '0.00')->assertJsonPath('data.void_reason', 'mistake');
        $this->postJson("/api/finance/invoices/$paid/void", ['reason' => 'again'])->assertConflict()->assertExactJson(['message' => 'The invoice is already void.']);
        $this->assertDatabaseHas('ledger_entries', ['invoice_id' => $paid, 'entry_type' => 'invoice_void', 'direction' => 'credit', 'amount' => '1150.50']);

        // A voided period can be invoiced again, and a void invoice accepts no payment.
        $again = $this->invoice($w, 'p1', '2027-06-01');
        $this->assertNotSame($paid, $again);
        $this->postJson("/api/finance/invoices/$paid/void", ['reason'])->assertUnprocessable();
        $this->getJson('/api/finance/invoices?status=void')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/finance/students/{$w['student']}/balance")->assertJsonPath('data.balance', '1150.50');
    }

    public function test_the_statement_lists_ledger_entries_with_a_running_balance(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $this->invoice($w, 'p1', '2027-06-01');
        $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '400', 'method' => 'cash'])->assertCreated();
        $payment = DB::table('payments')->value('id');
        $this->postJson("/api/finance/payments/$payment/refunds", ['invoice_id' => DB::table('invoices')->value('id'), 'amount' => '100', 'reason' => 'return'])->assertCreated();

        $rows = $this->getJson("/api/finance/students/{$w['student']}/statement")->assertOk()->assertJsonPath('meta.next_after_id', null)->json('data');
        $this->assertSame(['invoice', 'payment', 'refund'], array_column($rows, 'entry_type'));
        $this->assertSame(['debit', 'credit', 'debit'], array_column($rows, 'direction'));
        $this->assertSame(['1150.50', '750.50', '850.50'], array_column($rows, 'balance'));
        $this->getJson("/api/finance/students/{$w['student']}/statement?after_id={$rows[0]['id']}")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/finance/students/9999999/balance')->assertNotFound();
        $this->getJson("/api/finance/students/{$w['student']}/statement?limit=1")->assertUnprocessable();
    }

    public function test_the_database_keeps_financial_records_append_only_and_consistent(): void
    {
        $w = $this->world();
        $actor = $this->createUser();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $invoice = (int) $this->invoice($w, 'p1', '2027-06-01');
        $payment = (int) $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '100', 'method' => 'cash'])->json('data.id');
        $immutable = 'Financial records cannot be changed or removed.';

        foreach (['ledger_entries', 'invoice_lines', 'payments', 'payment_allocations'] as $table) {
            $this->assertThrowsSqlState(fn () => DB::table($table)->update(['id' => DB::raw('id')]), '23000', $immutable);
            $this->assertThrowsSqlState(fn () => DB::table($table)->delete(), '23000', $immutable);
        }
        $this->assertThrowsSqlState(fn () => DB::table('invoices')->delete(), '23000', $immutable);
        $this->assertThrowsSqlState(fn () => DB::table('invoices')->where('id', $invoice)->update(['total' => '1.00', 'subtotal' => '1.00']), '23000', $immutable);
        $this->assertThrowsSqlState(fn () => DB::table('invoices')->where('id', $invoice)->update(['notes' => 'edited']), '23000', $immutable);

        // Allocations cannot cross students, exceed the payment, exceed the invoice or repeat.
        $stranger = $this->createStudent();
        $strangerPayment = DB::table('payments')->insertGetId(['student_id' => $stranger, 'currency_code' => 'USD', 'amount' => '5000', 'method' => 'cash', 'received_by_user_id' => $actor]);
        $this->assertThrowsSqlState(fn () => DB::table('payment_allocations')->insert(['payment_id' => $strangerPayment, 'invoice_id' => $invoice, 'amount' => '10']), '23514', 'cannot be applied');
        $this->assertThrowsSqlState(fn () => DB::table('payment_allocations')->insert(['payment_id' => $payment, 'invoice_id' => $invoice, 'amount' => '100.01']), '23514', 'exceeds the unallocated amount');
        $big = DB::table('payments')->insertGetId(['student_id' => $w['student'], 'currency_code' => 'USD', 'amount' => '5000', 'method' => 'cash', 'received_by_user_id' => $actor]);
        $this->assertThrowsSqlState(fn () => DB::table('payment_allocations')->insert(['payment_id' => $big, 'invoice_id' => $invoice, 'amount' => '1150.51']), '23514', 'exceeds the amount due');
        DB::table('payment_allocations')->insert(['payment_id' => $big, 'invoice_id' => $invoice, 'amount' => '1']);
        $this->assertUniqueViolation(fn () => DB::table('payment_allocations')->insert(['payment_id' => $big, 'invoice_id' => $invoice, 'amount' => '1']), 'uq_allocation_pair');
        $this->assertThrowsSqlState(fn () => DB::table('refunds')->insert(['payment_id' => $big, 'invoice_id' => null, 'amount' => '5000.01', 'reason' => 'x', 'refunded_by_user_id' => $actor]), '23514', 'exceeds the unallocated');
    }

    public function test_money_columns_reject_negative_and_inconsistent_amounts(): void
    {
        $w = $this->world();
        $actor = $this->createUser();
        $category = $w['categories']['tuition'];

        $this->assertCheckViolation(fn () => DB::table('fee_structures')->insert(['academic_year_id' => $w['year'], 'grade_level_id' => $this->createGradeLevel($this->createEducationalStage()), 'fee_category_id' => $category, 'amount' => '-1']), 'chk_fee_structure_amount');
        $this->assertCheckViolation(fn () => DB::table('discounts')->insert(['code' => 'X', 'name_ar' => 'x', 'kind' => 'percentage', 'value' => '101']), 'chk_discount_value');
        $this->assertCheckViolation(fn () => DB::table('payments')->insert(['student_id' => $w['student'], 'currency_code' => 'USD', 'amount' => '0', 'method' => 'cash', 'received_by_user_id' => $actor]), 'chk_payment_amount');
        $this->assertCheckViolation(fn () => DB::table('invoices')->insert([
            'student_id' => $w['student'], 'academic_year_id' => $w['year'], 'currency_code' => 'USD', 'subtotal' => '100', 'discount_total' => '10', 'total' => '95',
            'issue_date' => '2026-09-01', 'due_date' => '2027-06-01', 'created_by_user_id' => $actor,
        ]), 'chk_invoice_amounts');
        // Two decimal places are the most that numeric(14,2) keeps: nothing finer can sneak into the books.
        $id = DB::table('payments')->insertGetId(['student_id' => $w['student'], 'currency_code' => 'USD', 'amount' => '10.005', 'method' => 'cash', 'received_by_user_id' => $actor]);
        $this->assertSame('10.01', DB::table('payments')->where('id', $id)->value('amount'));
    }

    public function test_an_invoice_whose_lines_do_not_add_up_cannot_commit(): void
    {
        $w = $this->world();
        $actor = $this->createUser();
        $invoice = DB::table('invoices')->insertGetId([
            'student_id' => $w['student'], 'academic_year_id' => $w['year'], 'currency_code' => 'USD', 'subtotal' => '100', 'discount_total' => '0', 'total' => '100',
            'issue_date' => '2026-09-01', 'due_date' => '2027-06-01', 'created_by_user_id' => $actor,
        ]);
        DB::table('invoice_lines')->insert(['invoice_id' => $invoice, 'fee_category_id' => $w['categories']['tuition'], 'description' => 'x', 'amount' => '90', 'line_total' => '90']);

        $this->assertThrowsSqlState(fn () => DB::statement('SET CONSTRAINTS ALL IMMEDIATE'), '23514', 'must add up to the invoice total');
    }

    public function test_finance_permissions_are_separate(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $invoice = $this->invoice($w, 'p1', '2027-06-01');
        $payment = (int) $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '10', 'method' => 'cash'])->json('data.id');

        $this->actingAs($this->userWithPermissions('finance.invoices.view', 'finance.payments.view', 'finance.fees.view', 'finance.discounts.view'), 'web');
        $this->getJson('/api/finance/invoices')->assertOk();
        $this->getJson("/api/finance/payments/$payment")->assertOk();
        $this->getJson("/api/finance/years/{$w['year']}/fee-structures")->assertOk();
        $this->postJson("/api/finance/years/{$w['year']}/invoices/generate", ['student_id' => $w['student'], 'due_date' => '2027-06-01'])->assertForbidden();
        $this->postJson("/api/finance/invoices/$invoice/void", ['reason' => 'nope'])->assertForbidden();
        $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '1', 'method' => 'cash'])->assertForbidden();
        $this->postJson("/api/finance/payments/$payment/refunds", ['amount' => '1', 'reason' => 'nope'])->assertForbidden();
        $this->getJson("/api/finance/students/{$w['student']}/balance")->assertForbidden();
        $this->postJson('/api/finance/fee-categories', ['code' => 'X', 'name_ar' => 'x'])->assertForbidden();
        $this->deleteJson('/api/finance/fee-assignments/1')->assertForbidden();

        $this->actingAs($this->userWithPermissions('finance.payments.manage'), 'web');
        $this->postJson("/api/finance/payments/$payment/refunds", ['amount' => '1', 'reason' => 'nope'])->assertForbidden();
        $this->getJson('/api/finance/payments')->assertForbidden();
        $this->actingAs($this->userWithPermissions('academic.students.view'), 'web');
        $this->getJson('/api/finance/invoices')->assertForbidden();
    }

    public function test_fee_assignments_and_discount_assignments_can_be_removed(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(...self::ALL), 'web');
        $base = "/api/finance/years/{$w['year']}/students/{$w['student']}";
        $fee = $this->postJson("$base/fee-assignments", ['fee_structure_id' => $w['structures']['bus']])->assertCreated()->json('data.id');
        $this->postJson("$base/fee-assignments", ['fee_structure_id' => $w['structures']['bus']])->assertConflict()->assertExactJson(['message' => 'The student already has that fee.']);
        $this->postJson("$base/fee-assignments", ['fee_structure_id' => 9999999])->assertConflict();
        $this->getJson("$base/fee-assignments")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.structure_amount', '200.00');
        $this->deleteJson("/api/finance/fee-assignments/$fee")->assertOk();
        $this->deleteJson("/api/finance/fee-assignments/$fee")->assertNotFound();

        $discount = $this->postJson("$base/discounts", ['discount_id' => $this->discount('D1', 'fixed', '5'), 'note' => ' sibling '])->assertCreated()->json('data.id');
        $this->getJson("$base/discounts")->assertOk()->assertJsonPath('data.0.note', 'sibling');
        $this->deleteJson("/api/finance/student-discounts/$discount")->assertOk();
        $this->postJson("$base/discounts", ['discount_id' => 9999999])->assertConflict();
        $this->postJson("/api/finance/years/9999999/students/{$w['student']}/fee-assignments", ['fee_structure_id' => 1])->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function world(bool $withFees = true): array
    {
        DB::table('school_profile')->updateOrInsert(['id' => 1], ['name' => 'Test School', 'currency_code' => 'USD']);
        $year = $this->createAcademicYear();
        $grade = $this->createGradeLevel($this->createEducationalStage());
        $section = $this->createClassSection($year, $grade);
        $student = $this->createStudent();
        $this->createEnrollment($student, $year, $grade, $section);
        $categories = [];
        $structures = [];
        if ($withFees) {
            foreach (['tuition' => ['1000.00', true], 'books' => ['150.50', true], 'bus' => ['200.00', false]] as $code => [$amount, $mandatory]) {
                $categories[$code] = DB::table('fee_categories')->insertGetId(['code' => $code.random_int(1, 99999), 'name_ar' => $code]);
                $structures[$code] = DB::table('fee_structures')->insertGetId([
                    'academic_year_id' => $year, 'grade_level_id' => $grade, 'fee_category_id' => $categories[$code], 'amount' => $amount, 'is_mandatory' => $mandatory,
                ]);
            }
        }

        return compact('year', 'grade', 'section', 'student', 'categories', 'structures');
    }

    private function discount(string $code, string $kind, string $value): int
    {
        return DB::table('discounts')->insertGetId(['code' => $code.random_int(1, 99999), 'name_ar' => $code, 'kind' => $kind, 'value' => $value]);
    }

    /** Issues an invoice through the API and returns its id. */
    private function invoice(array $w, string $period, string $due): string
    {
        return (string) $this->postJson("/api/finance/years/{$w['year']}/invoices/generate", ['student_id' => $w['student'], 'due_date' => $due, 'fee_period' => $period])
            ->assertCreated()->json('data.invoice_ids.0');
    }
}
