<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\InvoiceStatus;
use App\Exceptions\ConflictException;
use App\Exceptions\InvoiceNotVoidableException;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use App\Services\Notifications\Notifier;
use App\Support\Keyset;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class InvoiceService
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Invoices with what has been paid on them, read from the same database function the triggers use.
     *
     * @return Builder<Invoice>
     */
    public static function withNetPaid(): Builder
    {
        return Invoice::query()->select('invoices.*')->selectRaw('invoice_net_paid(invoices.id) AS net_paid');
    }

    /**
     * @param  array{after_id: int|null, student_id: string|null, status: string|null}  $filters
     * @return Collection<int, Invoice>
     */
    public function list(array $filters): Collection
    {
        $query = self::withNetPaid()->with('student')
            ->when($filters['student_id'] !== null, fn (Builder $q) => $q->where('student_id', (int) $filters['student_id']))
            ->when($filters['status'] !== null, fn (Builder $q) => $q->where('status', $filters['status']));
        Keyset::apply($query, $filters['after_id'], 'invoices', ['id' => 'desc']);

        return $query->get();
    }

    public function find(int $id): Invoice
    {
        return self::withNetPaid()->with(['student', 'lines', 'allocations', 'refunds'])->findOrFail($id);
    }

    /**
     * Bill an enrollment (one line for the course at the agreed price, unless lines are given) or a student directly.
     *
     * @param  array{enrollment_id?: int|null, student_id?: int|null, lines?: list<array{description: string, amount: string}>|null, due_date?: string|null, notes?: string|null}  $attributes
     */
    public function create(User $author, array $attributes): Invoice
    {
        $invoice = DB::transaction(function () use ($author, $attributes): Invoice {
            $studentId = $attributes['student_id'] ?? null;
            $lines = $attributes['lines'] ?? null;
            $enrollmentId = $attributes['enrollment_id'] ?? null;

            if ($enrollmentId !== null) {
                $enrollment = Enrollment::query()->with('group.course')->lockForUpdate()->findOrFail($enrollmentId);
                if (Invoice::query()->where('enrollment_id', $enrollment->id)->where('status', '<>', InvoiceStatus::Void->value)->exists()) {
                    throw new ConflictException('The enrollment already has an invoice. Void it before billing again.', 'enrollment_already_invoiced', ['enrollment_id' => $enrollment->id]);
                }
                $studentId = $enrollment->student_id;
                $lines ??= [[
                    'description' => $enrollment->group->course->name.' — '.$enrollment->group->name,
                    'amount' => $enrollment->agreed_price,
                ]];
            }

            $total = array_reduce($lines, static fn (BigDecimal $sum, array $line): BigDecimal => $sum->plus(Money::of($line['amount'])), BigDecimal::zero());
            $invoice = Invoice::query()->create([
                'student_id' => $studentId,
                'enrollment_id' => $enrollmentId,
                'total_amount' => Money::format($total),
                'due_date' => $attributes['due_date'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'created_by' => $author->id,
            ]);
            foreach ($lines as $line) {
                InvoiceLine::query()->create(['invoice_id' => $invoice->id, 'description' => $line['description'], 'amount' => Money::format(Money::of($line['amount']))]);
            }

            return $invoice;
        });

        $this->notifier->invoiceIssued($invoice->refresh());

        return $this->find($invoice->id);
    }

    public function void(Invoice $invoice, User $actor, string $reason): Invoice
    {
        DB::transaction(function () use ($invoice, $actor, $reason): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $netPaid = Money::of(DB::scalar('SELECT invoice_net_paid(?)', [$locked->id]));
            if ($locked->status === InvoiceStatus::Void || ! $netPaid->isZero()) {
                throw new InvoiceNotVoidableException(['invoice_id' => $locked->id]);
            }
            $locked->status = InvoiceStatus::Void;
            $locked->voided_at = CarbonImmutable::now();
            $locked->setAttribute('voided_by', $actor->id);
            $locked->void_reason = $reason;
            $locked->save();
        });

        return $this->find($invoice->id);
    }
}
