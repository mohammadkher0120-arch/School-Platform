<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'is_active'])]
class Subject extends Model
{
    use HasFactory;

    protected $table = 'public.subjects';

    public function curriculumSubjects(): HasMany
    {
        return $this->hasMany(CurriculumSubject::class, 'subject_id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
