<?php

namespace Database\Factories;

use App\Models\ClassSection;
use App\Models\StudentEnrollment;
use App\Models\StudentSectionTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentSectionTransfer>
 */
class StudentSectionTransferFactory extends Factory
{
    protected $model = StudentSectionTransfer::class;

    public function definition(): array
    {
        return [
            'from_enrollment_id' => StudentEnrollment::factory()->state(['status' => 'transferred', 'end_date' => fn (array $a): string => $a['enrollment_date']]),
            'student_id' => fn (array $a): int => StudentEnrollment::query()->whereKey($a['from_enrollment_id'])->value('student_id'),
            'academic_year_id' => fn (array $a): int => StudentEnrollment::query()->whereKey($a['from_enrollment_id'])->value('academic_year_id'),
            'from_class_section_id' => fn (array $a): int => StudentEnrollment::query()->whereKey($a['from_enrollment_id'])->value('class_section_id'),
            'to_class_section_id' => fn (array $a): int => ClassSection::factory()->create([
                'academic_year_id' => $a['academic_year_id'], 'grade_level_id' => ClassSection::query()->whereKey($a['from_class_section_id'])->value('grade_level_id'),
            ])->getKey(),
            'to_enrollment_id' => fn (array $a): int => StudentEnrollment::factory()->create([
                'student_id' => $a['student_id'], 'class_section_id' => $a['to_class_section_id'], 'enrollment_type' => 'transfer_internal',
            ])->getKey(),
            'transfer_date' => fn (array $a): string => (string) StudentEnrollment::query()->whereKey($a['from_enrollment_id'])->value('enrollment_date'),
            'transferred_by_user_id' => User::factory(),
        ];
    }
}
