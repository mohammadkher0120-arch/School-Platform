<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultPublication extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'public.result_publications';

    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    protected function casts(): array
    {
        return [
            'scale_snapshot' => 'array', 'pass_percentage' => 'decimal:2', 'published_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime', 'version' => 'integer', 'students_count' => 'integer',
        ];
    }
}
