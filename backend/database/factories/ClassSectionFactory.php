<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\GradeLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassSection>
 */
class ClassSectionFactory extends Factory
{
    protected $model = ClassSection::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'grade_level_id' => GradeLevel::factory(),
            'section_code' => 'S'.fake()->unique()->numerify('######'),
            'name_ar' => 'الشعبة '.fake()->unique()->numerify('####'),
            'capacity' => 30,
            'gender' => 'mixed',
            'is_active' => true,
        ];
    }
}
