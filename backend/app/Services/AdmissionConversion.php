<?php

namespace App\Services;

use App\Exceptions\DomainConflict;
use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\ClassSection;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns an accepted application into the student, the guardian relationship and the first enrollment.
 * Everything happens in one transaction, so a failed placement leaves the application accepted.
 */
class AdmissionConversion
{
    public function convert(int $applicationId, string $studentNumber, int $sectionId, string $enrollmentDate): AdmissionApplication
    {
        return DB::transaction(function () use ($applicationId, $studentNumber, $sectionId, $enrollmentDate): AdmissionApplication {
            $application = AdmissionApplication::query()->lockForUpdate()->find($applicationId);
            abort_if($application === null, 404);
            if ($application->status !== 'accepted') {
                throw new DomainConflict('Only an accepted application can be converted into a student.');
            }

            $year = AcademicYear::query()->lockForUpdate()->findOrFail($application->academic_year_id);
            if ($year->is_locked) {
                throw new DomainConflict('The academic year is locked.');
            }
            if ($enrollmentDate < $year->start_date->format('Y-m-d') || $enrollmentDate > $year->end_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['enrollment_date' => 'The enrollment date must be within the academic year.']);
            }
            $section = ClassSection::query()->where('academic_year_id', $year->getKey())->lockForUpdate()->find($sectionId);
            abort_if($section === null, 404);
            $this->requireEligibleSection($section, $application);

            $student = new Student([
                'name_ar' => $application->student_name_ar, 'name_en' => $application->student_name_en, 'gender' => $application->gender,
                'birth_date' => $application->birth_date?->format('Y-m-d'), 'birth_place' => $application->birth_place,
                'nationality' => $application->nationality, 'national_id' => $application->student_national_id,
                'admission_date' => $enrollmentDate,
            ]);
            $student->student_number = $studentNumber;
            $student->save();

            $guardian = $this->guardianFor($application);
            DB::table('public.guardian_student')->insert([
                'guardian_id' => $guardian->getKey(), 'student_id' => $student->getKey(), 'relationship_type' => $application->relationship_type,
                'is_primary_contact' => true, 'is_emergency_contact' => true, 'has_custody' => false, 'can_pickup' => false,
            ]);

            $enrollment = new StudentEnrollment(['enrollment_date' => $enrollmentDate, 'enrollment_type' => 'new_admission']);
            $enrollment->student_id = $student->getKey();
            $enrollment->academic_year_id = $year->getKey();
            $enrollment->grade_level_id = $section->grade_level_id;
            $enrollment->class_section_id = $section->getKey();
            $enrollment->status = 'active';
            $enrollment->save();

            $application->status = 'enrolled';
            $application->student_id = $student->getKey();
            $application->enrollment_id = $enrollment->getKey();
            $application->save();

            return $application;
        });
    }

    private function requireEligibleSection(ClassSection $section, AdmissionApplication $application): void
    {
        if ($section->grade_level_id !== $application->grade_level_id) {
            throw new DomainConflict('The class section belongs to a different grade than the application.');
        }
        if (! $section->is_active) {
            throw new DomainConflict('The class section is inactive.');
        }
        $eligible = match ($section->gender) {
            'boys' => $application->gender === 'male',
            'girls' => $application->gender === 'female',
            default => true,
        };
        if (! $eligible) {
            throw new DomainConflict('The applicant is not eligible for this class section.');
        }
        if ($section->capacity !== null
            && StudentEnrollment::query()->where('class_section_id', $section->getKey())->where('status', 'active')->count() >= $section->capacity) {
            throw new DomainConflict('The class section has reached capacity.');
        }
    }

    /**
     * Reuses the guardian with the same national ID so siblings share one record, otherwise creates one.
     */
    private function guardianFor(AdmissionApplication $application): Guardian
    {
        if ($application->guardian_national_id !== null) {
            $existing = Guardian::withTrashed()->where('national_id', $application->guardian_national_id)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->trashed() || ! $existing->is_active) {
                    throw new DomainConflict('The guardian with that identification is archived or inactive.');
                }

                return $existing;
            }
        }
        $guardian = new Guardian([
            'name_ar' => $application->guardian_name_ar, 'name_en' => $application->guardian_name_en, 'national_id' => $application->guardian_national_id,
            'primary_phone' => $application->guardian_phone, 'email' => $application->guardian_email,
        ]);
        $guardian->save();

        return $guardian;
    }
}
