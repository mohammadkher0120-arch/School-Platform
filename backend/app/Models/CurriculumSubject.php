<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['weekly_periods', 'is_elective'])]
class CurriculumSubject extends Model
{
    protected $table = 'public.curriculum_subjects';

    protected function casts(): array
    {
        return [
            'weekly_periods' => 'integer',
            'is_elective' => 'boolean',
        ];
    }
}
