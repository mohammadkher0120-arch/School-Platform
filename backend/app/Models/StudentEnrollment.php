<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['enrollment_date', 'enrollment_type'])]
class StudentEnrollment extends Model
{
    protected $table = 'public.student_enrollments';

    public static function isValidIdentifier(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[1-9][0-9]{0,18}\z/', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'grade_level_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'academic_year_id' => 'integer',
            'grade_level_id' => 'integer',
            'class_section_id' => 'integer',
            'enrollment_date' => 'immutable_date',
            'end_date' => 'immutable_date',
        ];
    }
}
