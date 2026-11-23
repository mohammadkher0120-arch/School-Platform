<?php

namespace App\Services;

use App\Exceptions\DomainConflict;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes the enrollments of one academic year and opens the next ones in a single transaction.
 * Either every decision is applied or none is.
 */
class YearEndPromotion
{
    public const OUTCOMES = ['promoted', 'retained', 'graduated'];

    /**
     * @param  list<array{enrollment_id: int, outcome: string, class_section_id: int|null}>  $decisions
     * @return array{promoted: int, retained: int, graduated: int, created_enrollment_ids: list<string>}
     */
    public function promote(int $sourceYear, int $targetYear, array $decisions): array
    {
        if ($sourceYear === $targetYear) {
            throw ValidationException::withMessages(['target_year_id' => 'Choose a different academic year as the target.']);
        }

        return DB::transaction(function () use ($sourceYear, $targetYear, $decisions): array {
            $years = AcademicYear::query()->whereIn('id', [$sourceYear, $targetYear])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $years->get($sourceYear);
            $target = $years->get($targetYear);
            abort_if($source === null || $target === null, 404);
            if ($target->is_locked) {
                throw new DomainConflict('The target academic year is locked.');
            }
            if ($target->start_date <= $source->start_date) {
                throw new DomainConflict('The target academic year must start after the source academic year.');
            }

            $enrollments = StudentEnrollment::query()->where('academic_year_id', $sourceYear)
                ->whereIn('id', array_column($decisions, 'enrollment_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $students = Student::query()->whereIn('id', $enrollments->pluck('student_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $sectionIds = array_values(array_unique(array_filter(array_column($decisions, 'class_section_id'))));
            $sections = ClassSection::query()->where('academic_year_id', $targetYear)->whereIn('id', $sectionIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $grades = GradeLevel::query()->whereIn('id', $sections->pluck('grade_level_id'))->get()->keyBy('id');
            $alreadyEnrolled = StudentEnrollment::query()->where('academic_year_id', $targetYear)
                ->whereIn('student_id', $enrollments->pluck('student_id'))->pluck('student_id')->flip();
            $load = StudentEnrollment::query()->whereIn('class_section_id', $sectionIds)->where('status', 'active')
                ->selectRaw('class_section_id, count(*) as total')->groupBy('class_section_id')->pluck('total', 'class_section_id')->all();

            $result = ['promoted' => 0, 'retained' => 0, 'graduated' => 0, 'created_enrollment_ids' => []];
            foreach ($decisions as $index => $decision) {
                $enrollment = $enrollments->get($decision['enrollment_id']);
                if ($enrollment === null) {
                    throw ValidationException::withMessages(["decisions.$index.enrollment_id" => 'The enrollment does not exist in the source academic year.']);
                }
                $student = $students->get($enrollment->student_id);
                $label = "Enrollment {$enrollment->getKey()}";
                if ($enrollment->status !== 'active') {
                    throw new DomainConflict("$label is not active and cannot be promoted.");
                }
                if ($decision['outcome'] !== 'graduated' && $student->status !== 'active') {
                    throw new DomainConflict("$label belongs to a student who is not active.");
                }
                if ($alreadyEnrolled->has($enrollment->student_id)) {
                    throw new DomainConflict("$label: the student already has an enrollment in the target academic year.");
                }

                $created = null;
                if ($decision['outcome'] === 'graduated') {
                    $student->status = 'graduated';
                } else {
                    $section = $sections->get($decision['class_section_id']);
                    if ($section === null) {
                        throw ValidationException::withMessages(["decisions.$index.class_section_id" => 'The class section does not exist in the target academic year.']);
                    }
                    $grade = $grades->get($section->grade_level_id);
                    $sameGrade = $section->grade_level_id === $enrollment->grade_level_id;
                    if (! $section->is_active || ! $grade->is_active) {
                        throw new DomainConflict("$label: the target class section or grade is inactive.");
                    }
                    if (($decision['outcome'] === 'retained') !== $sameGrade) {
                        throw new DomainConflict($sameGrade
                            ? "$label: a promoted student must move to a different grade."
                            : "$label: a retained student must stay in the same grade.");
                    }
                    $eligible = match ($section->gender) {
                        'boys' => $student->gender === 'male',
                        'girls' => $student->gender === 'female',
                        default => true,
                    };
                    if (! $eligible) {
                        throw new DomainConflict("$label: the student is not eligible for the target class section.");
                    }
                    $load[$section->getKey()] = ($load[$section->getKey()] ?? 0) + 1;
                    if ($section->capacity !== null && $load[$section->getKey()] > $section->capacity) {
                        throw new DomainConflict("$label: the target class section has reached capacity.");
                    }

                    $created = new StudentEnrollment(['enrollment_date' => $target->start_date->format('Y-m-d'), 'enrollment_type' => $decision['outcome'] === 'retained' ? 'repeater' : 'regular']);
                    $created->student_id = $student->getKey();
                    $created->academic_year_id = $target->getKey();
                    $created->grade_level_id = $section->grade_level_id;
                    $created->class_section_id = $section->getKey();
                    $created->status = 'active';
                }

                // The source row closes first so a row of the old year never competes with the new active one.
                $enrollment->status = $decision['outcome'];
                $enrollment->end_date = $source->end_date->format('Y-m-d');
                $enrollment->save();
                $student->save();
                if ($created !== null) {
                    $created->save();
                    $result['created_enrollment_ids'][] = (string) $created->getKey();
                    $alreadyEnrolled->put($student->getKey(), true);
                }
                $result[$decision['outcome']]++;
            }

            return $result;
        });
    }
}
