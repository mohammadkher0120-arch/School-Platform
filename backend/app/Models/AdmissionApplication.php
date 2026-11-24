<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'academic_year_id', 'grade_level_id', 'student_name_ar', 'student_name_en', 'gender', 'birth_date', 'birth_place', 'nationality',
    'student_national_id', 'guardian_name_ar', 'guardian_name_en', 'guardian_national_id', 'guardian_phone', 'guardian_email',
    'relationship_type',
])]
class AdmissionApplication extends Model
{
    use HasFactory;

    public const STATUSES = ['submitted', 'under_review', 'accepted', 'rejected', 'withdrawn', 'enrolled'];

    /** The decisions an operator may record. "enrolled" is reached only by converting an accepted application. */
    public const TRANSITIONS = [
        'submitted' => ['under_review', 'rejected', 'withdrawn'],
        'under_review' => ['accepted', 'rejected', 'withdrawn'],
        'accepted' => ['withdrawn'],
    ];

    protected $table = 'public.admission_applications';

    protected $attributes = ['status' => 'submitted', 'relationship_type' => 'father'];

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'grade_level_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'enrollment_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(AdmissionDocument::class, 'admission_application_id');
    }

    protected function casts(): array
    {
        return [
            'academic_year_id' => 'integer', 'grade_level_id' => 'integer', 'student_id' => 'integer', 'enrollment_id' => 'integer',
            'birth_date' => 'immutable_date', 'decided_at' => 'immutable_datetime',
        ];
    }
}
