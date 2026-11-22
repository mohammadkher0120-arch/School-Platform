<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_ar', 'name_en', 'capacity', 'room_number', 'gender', 'is_active'])]
class ClassSection extends Model
{
    protected $table = 'public.class_sections';

    protected function casts(): array
    {
        return [
            'academic_year_id' => 'integer',
            'grade_level_id' => 'integer',
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
