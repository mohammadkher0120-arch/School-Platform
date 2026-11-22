<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_ar', 'name_en', 'term_order', 'start_date', 'end_date'])]
class AcademicTerm extends Model
{
    protected $table = 'public.academic_terms';

    protected function casts(): array
    {
        return [
            'academic_year_id' => 'integer',
            'term_order' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'is_current' => 'boolean',
            'is_locked' => 'boolean',
        ];
    }
}
