<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's seat in a group, with the price agreed for it.
 *
 * @property int $id
 * @property int $student_id
 * @property int $group_id
 * @property string $agreed_price
 * @property EnrollmentStatus $status
 * @property CarbonImmutable $enrolled_at
 * @property CarbonImmutable|null $withdrawn_at
 * @property string|null $notes
 */
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory;

    protected $fillable = ['student_id', 'group_id', 'agreed_price', 'status', 'enrolled_at', 'withdrawn_at', 'notes'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'agreed_price' => 'decimal:2',
            'status' => EnrollmentStatus::class,
            'enrolled_at' => 'immutable_date',
            'withdrawn_at' => 'immutable_date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
