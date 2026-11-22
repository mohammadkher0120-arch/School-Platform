<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name_ar', 'name_en', 'specialization', 'qualification', 'hire_date', 'gender', 'birth_date'])]
class Teacher extends Model
{
    use SoftDeletes;

    protected $table = 'public.teachers';

    protected function casts(): array
    {
        return [
            'hire_date' => 'immutable_date',
            'birth_date' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }
}
