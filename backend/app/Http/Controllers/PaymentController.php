<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\AllocatePaymentRequest;
use App\Http\Requests\RefundPaymentRequest;
use App\Http\Requests\StorePaymentRequest;
use App\Services\Finance\PaymentRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly PaymentRecorder $recorder) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, ['student_id' => 'id', 'method' => StorePaymentRequest::METHODS, 'q' => 'text', 'from' => 'date', 'to' => 'date']);
        $query = DB::table('public.payments')->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['student_id'] !== null) {
            $query->where('student_id', (int) $filters['student_id']);
        }
        if ($filters['method'] !== null) {
            $query->where('method', $filters['method']);
        }
        if ($filters['q'] !== null) {
            $pattern = $this->likePattern($filters['q']);
            $query->where(fn ($match) => $match->where('receipt_number', 'ilike', $pattern)->orWhere('reference', 'ilike', $pattern)->orWhere('payer_name', 'ilike', $pattern));
        }
        if ($filters['from'] !== null) {
            $query->where('paid_on', '>=', $filters['from']);
        }
        if ($filters['to'] !== null) {
            $query->where('paid_on', '<=', $filters['to']);
        }
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }

        return $this->page($query->get(), fn (object $row): array => $this->present($row));
    }

    public function show(string $payment): JsonResponse
    {
        return $this->respond($this->detail($this->find($payment)));
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $allocations = isset($data['allocations'])
            ? array_map(fn (array $row): array => ['invoice_id' => (int) $row['invoice_id'], 'amount' => $row['amount']], $data['allocations'])
            : (($data['allocate'] ?? 'auto') === 'none' ? [] : null);
        $id = $this->recorder->record($data, $allocations, $request->user('web')->getAuthIdentifier());

        return $this->respond($this->detail($this->find((string) $id)), 201);
    }

    public function allocate(AllocatePaymentRequest $request, string $payment): JsonResponse
    {
        $id = $this->identifier($payment);
        $allocations = $request->validated('allocations');
        $this->recorder->allocate($id, $allocations === null ? null : array_map(
            fn (array $row): array => ['invoice_id' => (int) $row['invoice_id'], 'amount' => $row['amount']], $allocations,
        ));

        return $this->respond($this->detail($this->find($payment)));
    }

    public function refund(RefundPaymentRequest $request, string $payment): JsonResponse
    {
        $id = $this->identifier($payment);
        $data = $request->validated();
        DB::transaction(function () use ($id, $data, $request): void {
            abort_if(DB::table('public.payments')->where('id', $id)->lockForUpdate()->first() === null, 404);
            if (($data['invoice_id'] ?? null) !== null && ! DB::table('public.payment_allocations')->where(['payment_id' => $id, 'invoice_id' => $data['invoice_id']])->exists()) {
                $this->conflict('The payment was not applied to that invoice.');
            }
            DB::table('public.refunds')->insert([
                'payment_id' => $id, 'invoice_id' => $data['invoice_id'] ?? null, 'amount' => $data['amount'], 'reason' => $data['reason'],
                'refunded_by_user_id' => $request->user('web')->getAuthIdentifier(),
            ]);
        });

        return $this->respond($this->detail($this->find($payment)), 201);
    }

    private function find(string $id): object
    {
        $this->identifier($id);
        $row = DB::table('public.payments')->find($id);
        abort_if($row === null, 404);

        return $row;
    }

    private function detail(object $row): array
    {
        $allocations = DB::table('public.payment_allocations')->where('payment_id', $row->id)->orderBy('id')->get();
        $refunds = DB::table('public.refunds')->where('payment_id', $row->id)->orderBy('id')->get();
        $allocated = (string) ($allocations->sum('amount') ?: 0);
        $refundedUnapplied = (string) ($refunds->whereNull('invoice_id')->sum('amount') ?: 0);

        return $this->present($row) + [
            'unapplied_amount' => bcsub(bcsub($row->amount, $allocated, 2), $refundedUnapplied, 2),
            'allocations' => $allocations->map(fn (object $allocation): array => ['invoice_id' => (string) $allocation->invoice_id, 'amount' => $allocation->amount])->all(),
            'refunds' => $refunds->map(fn (object $refund): array => [
                'id' => (string) $refund->id, 'refund_number' => $refund->refund_number, 'invoice_id' => $refund->invoice_id === null ? null : (string) $refund->invoice_id,
                'amount' => $refund->amount, 'reason' => $refund->reason,
            ])->all(),
        ];
    }

    private function present(object $row): array
    {
        return [
            'id' => (string) $row->id, 'receipt_number' => $row->receipt_number, 'student_id' => (string) $row->student_id, 'currency_code' => $row->currency_code,
            'amount' => $row->amount, 'method' => $row->method, 'reference' => $row->reference, 'payer_name' => $row->payer_name, 'notes' => $row->notes,
            'paid_on' => $row->paid_on, 'received_by_user_id' => (string) $row->received_by_user_id,
        ];
    }
}
