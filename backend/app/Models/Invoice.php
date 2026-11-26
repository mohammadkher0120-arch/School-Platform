<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $invoice_number
 * @property int $student_id
 * @property int|null $enrollment_id
 * @property InvoiceStatus $status
 * @property string $total_amount
 * @property CarbonImmutable|null $due_date
 * @property string|null $notes
 * @property int $created_by
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property string|null $net_paid selected with InvoiceService::withNetPaid()
 */
class Invoice extends Model
{
    protected $fillable = ['student_id', 'enrollment_id', 'total_amount', 'due_date', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'total_amount' => 'decimal:2',
            'net_paid' => 'decimal:2',
            'due_date' => 'immutable_date',
            'voided_at' => 'immutable_datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }
}
