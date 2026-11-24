<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'pass_percentage', 'is_default', 'is_active'])]
class GradingScale extends Model
{
    use HasFactory;

    protected $table = 'public.grading_scales';

    protected $attributes = ['pass_percentage' => '50.00', 'is_default' => false, 'is_active' => true];

    public function bands(): HasMany
    {
        return $this->hasMany(GradingScaleBand::class, 'grading_scale_id');
    }

    protected function casts(): array
    {
        return ['pass_percentage' => 'decimal:2', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }
}
