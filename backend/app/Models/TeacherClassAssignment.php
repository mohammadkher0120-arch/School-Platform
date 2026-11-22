<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['end_date', 'is_active'])]
class TeacherClassAssignment extends Model
{
    public const ROLES = ['lead', 'co_teacher', 'assistant', 'substitute'];

    protected $table = 'public.teacher_class_assignments';

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }
}
