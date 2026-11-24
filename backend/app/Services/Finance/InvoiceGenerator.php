<?php

namespace App\Services\Finance;

use App\Exceptions\DomainConflict;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Issues invoices from the fee structure of the student's grade.
 *
 * An invoice holds every mandatory fee of the grade plus the optional fees assigned to the student. Discounts assigned to
 * the student for the year are applied per line, in discount order: a percentage discount is a share of the line amount,
 * a fixed discount scoped to a category is taken from that category's line, and a fixed discount without a category is
 * taken from the lines in order until it is used up. A discount never takes a line below zero.
 *
 * Generation is idempotent per student, academic year and fee period: an existing issued invoice is reported, not repeated.
 */
class InvoiceGenerator
{
    public const CREATED = 'created';

    public const EXISTS = 'exists';

    public const NO_FEES = 'no_fees';

    public const NO_ENROLLMENT = 'no_enrollment';

    /**
     * @return array{status: string, invoice_id: int|null}
     */
    public function generate(int $studentId, int $yearId, string $feePeriod, string $issueDate, string $dueDate, int $actorId): array
    {
        return DB::transaction(function () use ($studentId, $yearId, $feePeriod, $issueDate, $dueDate, $actorId): array {
            $currency = DB::table('public.school_profile')->value('currency_code');
            if ($currency === null) {
                throw new DomainConflict('Set the school currency before issuing invoices.');
            }
            $year = DB::table('public.academic_years')->where('id', $yearId)->first();
            abort_if($year === null, 404);
            if ($year->is_locked) {
                throw new DomainConflict('The academic year is locked.');
            }
            // The student row serialises invoicing of one student.
            $student = DB::table('public.students')->where('id', $studentId)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($student === null, 404);

            $existing = DB::table('public.invoices')->where(['student_id' => $studentId, 'academic_year_id' => $yearId, 'fee_period' => $feePeriod, 'status' => 'issued'])->value('id');
            if ($existing !== null) {
                return ['status' => self::EXISTS, 'invoice_id' => (int) $existing];
            }
            $enrollment = DB::table('public.student_enrollments')->where('student_id', $studentId)->where('academic_year_id', $yearId)
                ->whereIn('status', ['active', 'suspended'])->first(['grade_level_id']);
            if ($enrollment === null) {
                return ['status' => self::NO_ENROLLMENT, 'invoice_id' => null];
            }

            $lines = $this->lines($studentId, $yearId, (int) $enrollment->grade_level_id);
            if ($lines === []) {
                return ['status' => self::NO_FEES, 'invoice_id' => null];
            }
            $subtotal = BigDecimal::sum(...array_column($lines, 'amount'));
            $discount = BigDecimal::sum(...array_column($lines, 'discount_amount'));

            $invoiceId = (int) DB::table('public.invoices')->insertGetId([
                'student_id' => $studentId, 'academic_year_id' => $yearId, 'fee_period' => $feePeriod, 'currency_code' => $currency,
                'subtotal' => (string) $subtotal, 'discount_total' => (string) $discount, 'total' => (string) $subtotal->minus($discount),
                'issue_date' => $issueDate, 'due_date' => $dueDate, 'created_by_user_id' => $actorId,
            ]);
            foreach ($lines as $line) {
                DB::table('public.invoice_lines')->insert([
                    'invoice_id' => $invoiceId, 'fee_structure_id' => $line['fee_structure_id'], 'fee_category_id' => $line['fee_category_id'], 'description' => $line['description'],
                    'amount' => (string) $line['amount'], 'discount_amount' => (string) $line['discount_amount'], 'line_total' => (string) $line['amount']->minus($line['discount_amount']),
                    'discount_details' => json_encode($line['details'], JSON_THROW_ON_ERROR),
                ]);
            }

            return ['status' => self::CREATED, 'invoice_id' => $invoiceId];
        });
    }

    /**
     * @return list<array{fee_structure_id: int, fee_category_id: int, description: string, amount: BigDecimal, discount_amount: BigDecimal, details: list<array<string, string>>}>
     */
    private function lines(int $studentId, int $yearId, int $gradeId): array
    {
        $assigned = DB::table('public.student_fee_assignments')->where('student_id', $studentId)->pluck('amount_override', 'fee_structure_id');
        $structures = DB::table('public.fee_structures as structure')->join('public.fee_categories as category', 'category.id', '=', 'structure.fee_category_id')
            ->where('structure.academic_year_id', $yearId)->where('structure.grade_level_id', $gradeId)->where('structure.is_active', true)->where('category.is_active', true)
            ->where(fn ($query) => $query->where('structure.is_mandatory', true)->orWhereIn('structure.id', $assigned->keys()))
            ->orderBy('structure.id')->get(['structure.id', 'structure.fee_category_id', 'structure.amount', 'category.name_ar']);
        $discounts = DB::table('public.student_discounts as assignment')->join('public.discounts as discount', 'discount.id', '=', 'assignment.discount_id')
            ->where('assignment.student_id', $studentId)->where('assignment.academic_year_id', $yearId)->where('discount.is_active', true)
            ->orderBy('assignment.id')->get(['discount.id', 'discount.code', 'discount.kind', 'discount.value', 'assignment.fee_category_id']);

        // The pool of each uncategorised fixed discount, shared by all lines.
        $pools = [];
        foreach ($discounts as $discount) {
            if ($discount->kind === 'fixed' && $discount->fee_category_id === null) {
                $pools[$discount->id] = BigDecimal::of($discount->value);
            }
        }

        $lines = [];
        foreach ($structures as $structure) {
            $override = $assigned->get($structure->id);
            $amount = BigDecimal::of($override ?? $structure->amount)->toScale(2);
            $remaining = $amount;
            $details = [];
            foreach ($discounts as $discount) {
                if ($discount->fee_category_id !== null && (int) $discount->fee_category_id !== (int) $structure->fee_category_id) {
                    continue;
                }
                $cut = match (true) {
                    $discount->kind === 'percentage' => $amount->multipliedBy($discount->value)->dividedBy(100, 2, RoundingMode::HalfUp),
                    $discount->fee_category_id === null => $pools[$discount->id],
                    default => BigDecimal::of($discount->value),
                };
                $cut = $cut->isGreaterThan($remaining) ? $remaining : $cut;
                if ($cut->isZero()) {
                    continue;
                }
                if ($discount->kind === 'fixed' && $discount->fee_category_id === null) {
                    $pools[$discount->id] = $pools[$discount->id]->minus($cut);
                }
                $remaining = $remaining->minus($cut);
                $details[] = ['discount_id' => (string) $discount->id, 'code' => $discount->code, 'amount' => (string) $cut->toScale(2)];
            }
            $lines[] = [
                'fee_structure_id' => (int) $structure->id, 'fee_category_id' => (int) $structure->fee_category_id, 'description' => $structure->name_ar,
                'amount' => $amount, 'discount_amount' => $amount->minus($remaining)->toScale(2), 'details' => $details,
            ];
        }

        return $lines;
    }
}
