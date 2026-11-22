<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'student_id', 'academic_year_id', 'from_enrollment_id', 'to_enrollment_id',
    'from_class_section_id', 'to_class_section_id', 'transfer_date', 'transferred_by_user_id',
])]
class StudentSectionTransfer extends Model
{
    public $timestamps = false;

    protected $table = 'public.student_section_transfers';

    protected function casts(): array
    {
        return ['transfer_date' => 'immutable_date'];
    }
}
