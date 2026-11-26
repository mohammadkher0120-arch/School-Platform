<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Finance\StoreInvoiceRequest;
use App\Http\Requests\Finance\VoidInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\Finance\InvoiceService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['student_id' => 'id', 'status' => ['issued', 'partially_paid', 'paid', 'void']]);

        return $this->respondPage($this->invoices->list($filters), InvoiceResource::class);
    }

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        return $this->respond(new InvoiceResource($this->invoices->create($request->user(), $request->validated())), 201);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return $this->respond(new InvoiceResource($this->invoices->find($invoice->id)));
    }

    public function void(VoidInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        return $this->respond(new InvoiceResource($this->invoices->void($invoice, $request->user(), $request->validated('reason'))));
    }
}
