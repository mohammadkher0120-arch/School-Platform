<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['enrollment_date', 'enrollment_type'])]
class StudentEnrollment extends Model
{
    use HasFactory;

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

    public const TYPES = ['regular', 'new_admission', 'transfer_internal', 'transfer_external', 're_enrollment', 'repeater'];

    /** Types an operator may choose. Internal transfers are created only by the section transfer action. */
    public const MANUAL_TYPES = ['regular', 'new_admission', 'transfer_external', 're_enrollment', 'repeater'];

    public const STATUSES = ['active', 'transferred', 'withdrawn', 'promoted', 'retained', 'graduated', 'suspended'];

    public function toApi(bool $withNotes = false): array
    {
        return [
            ...$this->publicFields(),
            ...($withNotes ? ['notes' => $this->notes] : []),
        ];
    }

    private function publicFields(): array
    {
        return [
            'id' => (string) $this->getKey(),
            'student_id' => (string) $this->student_id,
            'academic_year_id' => (string) $this->academic_year_id,
            'grade_level_id' => (string) $this->grade_level_id,
            'class_section_id' => (string) $this->class_section_id,
            'enrollment_date' => $this->enrollment_date->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'enrollment_type' => $this->enrollment_type,
            'status' => $this->status,
        ];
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
