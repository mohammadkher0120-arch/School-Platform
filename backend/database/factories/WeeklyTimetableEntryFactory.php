<?php

namespace Database\Factories;

use App\Models\AcademicTerm;
use App\Models\SchoolPeriod;
use App\Models\TeacherClassAssignment;
use App\Models\WeeklyTimetableEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeeklyTimetableEntry>
 */
class WeeklyTimetableEntryFactory extends Factory
{
    protected $model = WeeklyTimetableEntry::class;

    public function definition(): array
    {
        return [
            'teacher_class_assignment_id' => TeacherClassAssignment::factory(),
            'academic_year_id' => fn (array $a): int => TeacherClassAssignment::query()->whereKey($a['teacher_class_assignment_id'])->value('academic_year_id'),
            'class_section_id' => fn (array $a): int => TeacherClassAssignment::query()->whereKey($a['teacher_class_assignment_id'])->value('class_section_id'),
            'teacher_id' => fn (array $a): int => TeacherClassAssignment::query()->whereKey($a['teacher_class_assignment_id'])->value('teacher_id'),
            'subject_id' => fn (array $a): int => TeacherClassAssignment::query()->whereKey($a['teacher_class_assignment_id'])->value('subject_id'),
            'academic_term_id' => fn (array $a): int => AcademicTerm::factory()->create(['academic_year_id' => $a['academic_year_id']])->getKey(),
            'school_period_id' => fn (array $a): int => SchoolPeriod::factory()->create(['academic_year_id' => $a['academic_year_id'], 'academic_term_id' => $a['academic_term_id']])->getKey(),
            'weekday' => 2,
            'start_time' => fn (array $a): string => (string) SchoolPeriod::query()->whereKey($a['school_period_id'])->value('start_time'),
            'end_time' => fn (array $a): string => (string) SchoolPeriod::query()->whereKey($a['school_period_id'])->value('end_time'),
            'term_start_date' => fn (array $a): string => (string) AcademicTerm::query()->whereKey($a['academic_term_id'])->value('start_date'),
            'term_end_date' => fn (array $a): string => (string) AcademicTerm::query()->whereKey($a['academic_term_id'])->value('end_date'),
        ];
    }
}
