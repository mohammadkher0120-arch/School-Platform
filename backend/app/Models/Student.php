<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name_ar', 'name_en', 'gender', 'birth_date', 'admission_date'])]
class Student extends Model
{
    use SoftDeletes;

    protected $table = 'public.students';

    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date',
            'admission_date' => 'immutable_date',
        ];
    }
}
