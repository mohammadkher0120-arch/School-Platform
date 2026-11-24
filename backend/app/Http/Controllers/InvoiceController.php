<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\GenerateInvoicesRequest;
use App\Http\Requests\VoidInvoiceRequest;
use App\Jobs\NotifyInvoiceIssued;
use App\Services\Finance\InvoiceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    use RespondsWithJson;

    private const NET_PAID = '(coalesce((select sum(amount) from public.payment_allocations where invoice_id = invoice.id), 0) - coalesce((select sum(amount) from public.refunds where invoice_id = invoice.id), 0))';

    private const MAX_BULK = 2000;

    public function __construct(private readonly InvoiceGenerator $generator) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, [
            'student_id' => 'id', 'academic_year_id' => 'id', 'status' => ['issued', 'void'], 'payment_status' => ['unpaid', 'partial', 'paid'], 'q' => 'text',
        ]);
        $query = DB::table('public.invoices as invoice')->selectRaw('invoice.*, '.self::NET_PAID.' as net_paid')->orderBy('invoice.id')->limit(self::PAGE_SIZE + 1);
        foreach (['student_id', 'academic_year_id'] as $column) {
            if ($filters[$column] !== null) {
                $query->where('invoice.'.$column, (int) $filters[$column]);
            }
        }
        if ($filters['status'] !== null) {
            $query->where('invoice.status', $filters['status']);
        }
        match ($filters['payment_status']) {
            'unpaid' => $query->where('invoice.status', 'issued')->where('invoice.total', '>', 0)->whereRaw(self::NET_PAID.' = 0'),
            'partial' => $query->where('invoice.status', 'issued')->whereRaw(self::NET_PAID.' > 0 and '.self::NET_PAID.' < invoice.total'),
            'paid' => $query->where('invoice.status', 'issued')->whereRaw(self::NET_PAID.' >= invoice.total'),
            default => null,
        };
        if ($filters['q'] !== null) {
            $query->where('invoice.invoice_number', 'ilike', $this->likePattern($filters['q']));
        }
        if ($filters['after_id'] !== null) {
            $query->where('invoice.id', '>', $filters['after_id']);
        }

        return $this->page($query->get(), $this->present(...));
    }

    public function show(string $invoice): JsonResponse
    {
        $this->identifier($invoice);
        $row = DB::table('public.invoices as invoice')->selectRaw('invoice.*, '.self::NET_PAID.' as net_paid')->where('invoice.id', $invoice)->first();
        abort_if($row === null, 404);
        $lines = DB::table('public.invoice_lines')->where('invoice_id', $row->id)->orderBy('id')->get()->map(fn (object $line): array => [
            'id' => (string) $line->id, 'fee_structure_id' => $line->fee_structure_id === null ? null : (string) $line->fee_structure_id,
            'fee_category_id' => (string) $line->fee_category_id, 'description' => $line->description, 'amount' => $line->amount,
            'discount_amount' => $line->discount_amount, 'line_total' => $line->line_total, 'discount_details' => json_decode($line->discount_details, true),
        ])->all();
        $applications = DB::table('public.payment_allocations as allocation')->join('public.payments as payment', 'payment.id', '=', 'allocation.payment_id')
            ->where('allocation.invoice_id', $row->id)->orderBy('allocation.id')->get(['allocation.payment_id', 'payment.receipt_number', 'allocation.amount'])
            ->map(fn (object $application): array => ['payment_id' => (string) $application->payment_id, 'receipt_number' => $application->receipt_number, 'amount' => $application->amount])->all();

        return $this->respond($this->present($row) + ['lines' => $lines, 'applications' => $applications]);
    }

    public function generate(GenerateInvoicesRequest $request, string $year): JsonResponse
    {
        $data = $request->validated();
        $yearId = $this->identifier($year);
        abort_unless(DB::table('public.academic_years')->where('id', $yearId)->exists(), 404);
        $actor = $request->user('web')->getAuthIdentifier();
        $issue = $data['issue_date'] ?? CarbonImmutable::now()->toDateString();
        $period = $data['fee_period'] ?? 'annual';
        if ($data['due_date'] < $issue) {
            throw ValidationException::withMessages(['due_date' => 'The due date must be on or after the issue date.']);
        }

        $students = $this->students($yearId, $data);
        if (count($students) > self::MAX_BULK) {
            $this->conflict('Generate invoices for at most '.self::MAX_BULK.' students at a time.');
        }
        $report = ['created' => 0, 'exists' => 0, 'no_fees' => 0, 'no_enrollment' => 0, 'invoice_ids' => []];
        foreach ($students as $studentId) {
            $result = $this->generator->generate($studentId, $yearId, $period, $issue, $data['due_date'], $actor);
            $report[$result['status']]++;
            if ($result['status'] === InvoiceGenerator::CREATED) {
                $report['invoice_ids'][] = (string) $result['invoice_id'];
            }
        }

        foreach ($report['invoice_ids'] as $invoiceId) {
            NotifyInvoiceIssued::dispatch((int) $invoiceId);
        }

        return $this->respond($report, $report['created'] > 0 ? 201 : 200);
    }

    public function void(VoidInvoiceRequest $request, string $invoice): JsonResponse
    {
        $id = $this->identifier($invoice);
        DB::transaction(function () use ($id, $request): void {
            $row = DB::table('public.invoices')->where('id', $id)->lockForUpdate()->first();
            abort_if($row === null, 404);
            if ($row->status !== 'issued') {
                $this->conflict('The invoice is already void.');
            }
            DB::table('public.invoices')->where('id', $id)->update([
                'status' => 'void', 'voided_at' => now(), 'voided_by_user_id' => $request->user('web')->getAuthIdentifier(), 'void_reason' => $request->validated('reason'),
            ]);
        });

        return $this->show($invoice);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function students(int $yearId, array $data): array
    {
        if (($data['student_id'] ?? null) !== null) {
            return [(int) $data['student_id']];
        }
        $query = DB::table('public.student_enrollments')->where('academic_year_id', $yearId)->whereIn('status', ['active', 'suspended']);
        if (($data['class_section_id'] ?? null) !== null) {
            abort_unless(DB::table('public.class_sections')->where('academic_year_id', $yearId)->where('id', $data['class_section_id'])->exists(), 404);
            $query->where('class_section_id', $data['class_section_id']);
        } else {
            abort_unless(DB::table('public.grade_levels')->where('id', $data['grade_level_id'])->exists(), 404);
            $query->where('grade_level_id', $data['grade_level_id']);
        }

        return $query->orderBy('student_id')->pluck('student_id')->map(fn ($id): int => (int) $id)->all();
    }

    private function present(object $row): array
    {
        $paid = (string) $row->net_paid;
        $due = bcsub($row->total, $paid, 2);

        return [
            'id' => (string) $row->id, 'invoice_number' => $row->invoice_number, 'student_id' => (string) $row->student_id,
            'academic_year_id' => (string) $row->academic_year_id, 'fee_period' => $row->fee_period, 'status' => $row->status,
            'currency_code' => $row->currency_code, 'subtotal' => $row->subtotal, 'discount_total' => $row->discount_total, 'total' => $row->total,
            'amount_paid' => bcadd($paid, '0', 2), 'amount_due' => $row->status === 'void' ? '0.00' : $due,
            'payment_status' => match (true) {
                $row->status === 'void' => 'void',
                bccomp($paid, $row->total, 2) >= 0 => 'paid',
                bccomp($paid, '0', 2) > 0 => 'partial',
                default => 'unpaid',
            },
            'issue_date' => $row->issue_date, 'due_date' => $row->due_date, 'notes' => $row->notes, 'void_reason' => $row->void_reason,
        ];
    }
}
