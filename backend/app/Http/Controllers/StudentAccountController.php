<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Services\Finance\StudentAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentAccountController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly StudentAccount $account) {}

    public function balance(string $student): JsonResponse
    {
        return $this->respond(['student_id' => (string) $this->student($student)] + $this->account->balance((int) $student));
    }

    public function statement(Request $request, string $student): JsonResponse
    {
        $filters = $this->listQuery($request);
        $id = $this->student($student);
        $entries = $this->account->statement($id, $filters['after_id'], self::PAGE_SIZE + 1);

        return $this->page($entries, fn (object $entry): array => [
            'id' => (string) $entry->id, 'entry_type' => $entry->entry_type, 'direction' => $entry->direction, 'amount' => $entry->amount,
            'currency_code' => $entry->currency_code, 'invoice_id' => $entry->invoice_id === null ? null : (string) $entry->invoice_id,
            'payment_id' => $entry->payment_id === null ? null : (string) $entry->payment_id, 'refund_id' => $entry->refund_id === null ? null : (string) $entry->refund_id,
            'description' => $entry->description, 'balance' => $entry->balance, 'created_at' => CarbonImmutable::parse($entry->created_at)->toIso8601String(),
        ]);
    }

    private function student(string $student): int
    {
        $id = $this->identifier($student);
        abort_unless(DB::table('public.students')->where('id', $id)->exists(), 404);

        return $id;
    }
}
