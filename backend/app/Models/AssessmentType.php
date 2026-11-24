<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'is_active'])]
class AssessmentType extends Model
{
    use HasFactory;

    protected $table = 'public.assessment_types';

    protected $attributes = ['is_active' => true];

    public function weights(): HasMany
    {
        return $this->hasMany(AssessmentWeight::class, 'assessment_type_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class, 'assessment_type_id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
