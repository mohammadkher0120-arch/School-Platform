<?php

namespace Database\Factories;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\SchoolPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchoolPeriod>
 */
class SchoolPeriodFactory extends Factory
{
    protected $model = SchoolPeriod::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'academic_term_id' => fn (array $attributes): int => AcademicTerm::factory()->create(['academic_year_id' => $attributes['academic_year_id']])->getKey(),
            'period_number' => 1,
            'start_time' => '08:00',
            'end_time' => '08:45',
        ];
    }
}
