<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\InvoiceResource;
use App\Http\Resources\LedgerEntryResource;
use App\Http\Resources\PaymentResource;
use App\Models\Student;
use App\Services\Access\AccessScope;
use App\Services\Finance\StudentAccountService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StudentAccountController extends Controller
{
    public function __construct(private readonly StudentAccountService $accounts) {}

    /** The ledger with a running balance, oldest first, plus the account summary. */
    public function statement(Request $request, Student $student): JsonResponse
    {
        $page = Keyset::page($this->accounts->statement($student, Keyset::parse($request)['after_id']), static fn ($entry): array => (new LedgerEntryResource($entry))->resolve());

        return $this->respond($page['data'], 200, $page['meta'] + ['summary' => $this->accounts->summary($student)]);
    }

    /** The signed-in student's invoices, payments and balance. */
    public function mine(Request $request, AccessScope $scope): JsonResponse
    {
        $studentId = $scope->studentId($request->user());
        if ($studentId === null) {
            return $this->respond(['summary' => null, 'invoices' => [], 'payments' => []]);
        }
        $overview = $this->accounts->overview(Student::query()->findOrFail($studentId));

        return $this->respond([
            'summary' => $overview['summary'],
            'invoices' => InvoiceResource::collection($overview['invoices'])->resolve($request),
            'payments' => PaymentResource::collection($overview['payments'])->resolve($request),
        ]);
    }
}
