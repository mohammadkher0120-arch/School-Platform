<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMarkCorrection extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'public.student_mark_corrections';

    public function mark(): BelongsTo
    {
        return $this->belongsTo(StudentMark::class, 'student_mark_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by_user_id');
    }

    protected function casts(): array
    {
        return [
            'previous_score' => 'decimal:4',
            'new_score' => 'decimal:4',
        ];
    }
}
