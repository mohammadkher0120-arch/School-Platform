<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'display_order', 'is_active'])]
class EducationalStage extends Model
{
    use HasFactory;

    public const CODES = ['primary', 'middle', 'secondary'];

    protected $table = 'public.educational_stages';

    public function grades(): HasMany
    {
        return $this->hasMany(GradeLevel::class, 'educational_stage_id');
    }

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
