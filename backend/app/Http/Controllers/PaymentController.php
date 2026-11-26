<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Finance\AllocatePaymentRequest;
use App\Http\Requests\Finance\RefundPaymentRequest;
use App\Http\Requests\Finance\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\Finance\PaymentService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request): JsonResponse
    {
        return $this->respondPage($this->payments->list(Keyset::parse($request, ['student_id' => 'id'])), PaymentResource::class);
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $attributes = $request->safe()->except(['allocations', 'auto_allocate']);
        $payment = $this->payments->record($request->user(), $attributes, $request->validated('allocations'), (bool) $request->validated('auto_allocate', false));

        return $this->respond(new PaymentResource($payment), 201);
    }

    public function allocate(AllocatePaymentRequest $request, Payment $payment): JsonResponse
    {
        $allocations = $request->validated('auto_allocate') === true ? null : $request->validated('allocations');

        return $this->respond(new PaymentResource($this->payments->allocate($payment, $request->user(), $allocations)));
    }

    public function refund(RefundPaymentRequest $request, Payment $payment): JsonResponse
    {
        $refunded = $this->payments->refund($payment, $request->user(), $request->validated('amount'), $request->validated('reason'), $request->validated('invoice_id'));

        return $this->respond(new PaymentResource($refunded), 201);
    }
}
