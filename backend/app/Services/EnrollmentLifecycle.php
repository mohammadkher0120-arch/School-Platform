<?php

namespace App\Services;

use App\Exceptions\DomainConflict;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The status changes of an existing enrollment: withdrawal, suspension and reinstatement.
 * The student record follows the enrollment so that both always describe the same situation.
 */
class EnrollmentLifecycle
{
    /** Enrollment statuses from which each action may start. */
    private const STARTS = [
        'withdraw' => ['active', 'suspended'],
        'suspend' => ['active'],
        'reinstate' => ['suspended', 'withdrawn'],
    ];

    public function withdraw(int $year, int $enrollment, string $endDate, ?string $notes): StudentEnrollment
    {
        return $this->apply('withdraw', $year, $enrollment, $notes, function (StudentEnrollment $record, Student $student, AcademicYear $academicYear, ClassSection $section) use ($endDate): void {
            if ($endDate < $record->enrollment_date->format('Y-m-d') || $endDate > $academicYear->end_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['end_date' => 'The end date must fall between the enrollment date and the end of the academic year.']);
            }
            $attendedLater = DB::table('public.student_attendance_records as record')
                ->join('public.attendance_sessions as session', 'session.id', '=', 'record.attendance_session_id')
                ->where('record.student_enrollment_id', $record->getKey())->where('session.attendance_date', '>', $endDate)->exists();
            $markedLater = DB::table('public.student_marks')->where('student_enrollment_id', $record->getKey())->where('scheduled_date', '>', $endDate)->exists();
            if ($attendedLater || $markedLater) {
                throw new DomainConflict('The enrollment has attendance or marks after the withdrawal date.');
            }
            $record->status = 'withdrawn';
            $record->end_date = $endDate;
            $student->status = 'withdrawn';
        });
    }

    public function suspend(int $year, int $enrollment, ?string $notes): StudentEnrollment
    {
        return $this->apply('suspend', $year, $enrollment, $notes, function (StudentEnrollment $record, Student $student): void {
            $record->status = 'suspended';
            $student->status = 'suspended';
        });
    }

    public function reinstate(int $year, int $enrollment, ?string $notes): StudentEnrollment
    {
        return $this->apply('reinstate', $year, $enrollment, $notes, function (StudentEnrollment $record, Student $student, AcademicYear $academicYear, ClassSection $section): void {
            if (! in_array($student->status, ['suspended', 'withdrawn'], true)) {
                throw new DomainConflict('The student status does not allow the enrollment to be reinstated.');
            }
            if (! $section->is_active) {
                throw new DomainConflict('The class section is inactive.');
            }
            if ($section->capacity !== null) {
                $active = StudentEnrollment::query()->where('class_section_id', $section->getKey())->where('status', 'active')->count();
                if ($active >= $section->capacity) {
                    throw new DomainConflict('The class section has reached capacity.');
                }
            }
            $record->status = 'active';
            $record->end_date = null;
            $student->status = 'active';
        });
    }

    /**
     * @param  callable(StudentEnrollment, Student, AcademicYear, ClassSection): void  $change
     */
    private function apply(string $action, int $year, int $enrollment, ?string $notes, callable $change): StudentEnrollment
    {
        return DB::transaction(function () use ($action, $year, $enrollment, $notes, $change): StudentEnrollment {
            $academicYear = AcademicYear::query()->lockForUpdate()->find($year);
            abort_if($academicYear === null, 404);
            if ($academicYear->is_locked) {
                throw new DomainConflict('The academic year is locked.');
            }
            // The section and student are locked before the enrollment, as in section transfers.
            $discovered = StudentEnrollment::query()->where('academic_year_id', $year)->find($enrollment);
            abort_if($discovered === null, 404);
            $section = ClassSection::query()->lockForUpdate()->findOrFail($discovered->class_section_id);
            $student = Student::query()->lockForUpdate()->findOrFail($discovered->student_id);
            $record = StudentEnrollment::query()->lockForUpdate()->findOrFail($enrollment);

            if (! in_array($record->status, self::STARTS[$action], true)) {
                throw new DomainConflict("An enrollment with status {$record->status} cannot be changed with this action.");
            }
            $change($record, $student, $academicYear, $section);
            if ($notes !== null) {
                $record->notes = $notes;
            }
            $record->save();
            $student->save();

            return $record;
        });
    }
}
