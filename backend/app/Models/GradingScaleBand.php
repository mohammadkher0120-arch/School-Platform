<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['label', 'name_ar', 'name_en', 'min_percentage', 'max_percentage', 'grade_point'])]
class GradingScaleBand extends Model
{
    use HasFactory;

    protected $table = 'public.grading_scale_bands';

    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id');
    }

    protected function casts(): array
    {
        return ['min_percentage' => 'decimal:2', 'max_percentage' => 'decimal:2', 'grade_point' => 'decimal:2'];
    }
}
