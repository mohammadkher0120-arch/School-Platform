<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['enrollment_date', 'enrollment_type'])]
class StudentEnrollment extends Model
{
    protected $table = 'public.student_enrollments';

    public static function isValidIdentifier(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[1-9][0-9]{0,18}\z/', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0);
    }

    protected function casts(): array
    {
        return [
            'enrollment_date' => 'immutable_date',
            'end_date' => 'immutable_date',
        ];
    }
}
