<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'level_order', 'is_active'])]
class GradeLevel extends Model
{
    use HasFactory;

    protected $table = 'public.grade_levels';

    public function stage(): BelongsTo
    {
        return $this->belongsTo(EducationalStage::class, 'educational_stage_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(ClassSection::class, 'grade_level_id');
    }

    public function curriculumSubjects(): HasMany
    {
        return $this->hasMany(CurriculumSubject::class, 'grade_level_id');
    }

    protected function casts(): array
    {
        return [
            'educational_stage_id' => 'integer',
            'level_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
