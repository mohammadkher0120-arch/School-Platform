<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'student_id', 'academic_year_id', 'from_enrollment_id', 'to_enrollment_id',
    'from_class_section_id', 'to_class_section_id', 'transfer_date', 'transferred_by_user_id',
])]
class StudentSectionTransfer extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'public.student_section_transfers';

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function fromEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'from_enrollment_id');
    }

    public function toEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'to_enrollment_id');
    }

    public function fromSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'from_class_section_id');
    }

    public function toSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'to_class_section_id');
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by_user_id');
    }

    protected function casts(): array
    {
        return ['transfer_date' => 'immutable_date'];
    }
}
