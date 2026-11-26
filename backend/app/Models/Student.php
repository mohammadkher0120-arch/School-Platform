<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StudentStatus;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $student_number
 * @property string $full_name
 * @property string|null $phone
 * @property string|null $guardian_name
 * @property string|null $guardian_phone
 * @property StudentStatus $status
 */
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['student_number', 'full_name', 'phone', 'guardian_name', 'guardian_phone'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['status' => StudentStatus::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
