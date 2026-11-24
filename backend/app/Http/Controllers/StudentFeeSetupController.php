<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\AssignDiscountRequest;
use App\Http\Requests\AssignFeeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Per-student fee choices: optional fees the student takes, and the discounts or scholarships granted for a year.
 * They shape the next invoice. Invoices already issued are never rewritten.
 */
class StudentFeeSetupController extends Controller
{
    use RespondsWithJson;

    public function fees(Request $request, string $year, string $student): JsonResponse
    {
        $filters = $this->listQuery($request);
        [$yearId, $studentId] = $this->scope($year, $student);
        $query = DB::table('public.student_fee_assignments as assignment')->join('public.fee_structures as structure', 'structure.id', '=', 'assignment.fee_structure_id')
            ->where('assignment.student_id', $studentId)->where('structure.academic_year_id', $yearId)->orderBy('assignment.id')->limit(self::PAGE_SIZE + 1)
            ->select('assignment.id', 'assignment.fee_structure_id', 'assignment.amount_override', 'structure.amount', 'structure.fee_category_id');
        if ($filters['after_id'] !== null) {
            $query->where('assignment.id', '>', $filters['after_id']);
        }

        return $this->page($query->get(), fn (object $row): array => [
            'id' => (string) $row->id, 'fee_structure_id' => (string) $row->fee_structure_id, 'fee_category_id' => (string) $row->fee_category_id,
            'structure_amount' => $row->amount, 'amount_override' => $row->amount_override,
        ]);
    }

    public function assignFee(AssignFeeRequest $request, string $year, string $student): JsonResponse
    {
        $attributes = $request->validated();
        [$yearId, $studentId] = $this->scope($year, $student);
        $id = DB::transaction(function () use ($yearId, $studentId, $attributes, $request): int {
            $structure = DB::table('public.fee_structures')->where('id', $attributes['fee_structure_id'])->where('academic_year_id', $yearId)->where('is_active', true)->first();
            if ($structure === null) {
                $this->conflict('The fee does not exist in this academic year or is inactive.');
            }

            return (int) DB::table('public.student_fee_assignments')->insertGetId([
                'student_id' => $studentId, 'fee_structure_id' => $structure->id, 'amount_override' => $attributes['amount_override'] ?? null,
                'created_by_user_id' => $request->user('web')->getAuthIdentifier(),
            ]);
        });

        return $this->respond(['id' => (string) $id], 201);
    }

    public function removeFee(string $assignment): JsonResponse
    {
        $this->identifier($assignment);
        abort_if(DB::table('public.student_fee_assignments')->where('id', $assignment)->delete() === 0, 404);

        return $this->message('The fee assignment was removed.', 200);
    }

    public function discounts(Request $request, string $year, string $student): JsonResponse
    {
        $filters = $this->listQuery($request);
        [$yearId, $studentId] = $this->scope($year, $student);
        $query = DB::table('public.student_discounts')->where('student_id', $studentId)->where('academic_year_id', $yearId)->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }

        return $this->page($query->get(), fn (object $row): array => [
            'id' => (string) $row->id, 'discount_id' => (string) $row->discount_id,
            'fee_category_id' => $row->fee_category_id === null ? null : (string) $row->fee_category_id, 'note' => $row->note,
        ]);
    }

    public function assignDiscount(AssignDiscountRequest $request, string $year, string $student): JsonResponse
    {
        $attributes = $request->validated();
        [$yearId, $studentId] = $this->scope($year, $student);
        $id = DB::transaction(function () use ($yearId, $studentId, $attributes, $request): int {
            if (! DB::table('public.discounts')->where('id', $attributes['discount_id'])->where('is_active', true)->exists()) {
                $this->conflict('The discount is inactive or does not exist.');
            }
            if (($attributes['fee_category_id'] ?? null) !== null && ! DB::table('public.fee_categories')->where('id', $attributes['fee_category_id'])->exists()) {
                $this->conflict('The fee category does not exist.');
            }

            return (int) DB::table('public.student_discounts')->insertGetId([
                'student_id' => $studentId, 'academic_year_id' => $yearId, 'discount_id' => $attributes['discount_id'],
                'fee_category_id' => $attributes['fee_category_id'] ?? null, 'note' => $attributes['note'] ?? null,
                'created_by_user_id' => $request->user('web')->getAuthIdentifier(),
            ]);
        });

        return $this->respond(['id' => (string) $id], 201);
    }

    public function removeDiscount(string $assignment): JsonResponse
    {
        $this->identifier($assignment);
        abort_if(DB::table('public.student_discounts')->where('id', $assignment)->delete() === 0, 404);

        return $this->message('The discount assignment was removed.', 200);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function scope(string $year, string $student): array
    {
        $yearId = $this->identifier($year);
        $studentId = $this->identifier($student);
        abort_unless(DB::table('public.academic_years')->where('id', $yearId)->exists() && DB::table('public.students')->where('id', $studentId)->whereNull('deleted_at')->exists(), 404);

        return [$yearId, $studentId];
    }
}
