<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\SchoolHoliday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchoolHoliday>
 */
class SchoolHolidayFactory extends Factory
{
    protected $model = SchoolHoliday::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'name_ar' => 'عطلة '.fake()->unique()->numerify('####'),
            'holiday_type' => 'holiday',
            'start_date' => fn (array $attributes): string => CarbonImmutable::parse((string) AcademicYear::query()->whereKey($attributes['academic_year_id'])->value('start_date'))->addDays(60)->toDateString(),
            'end_date' => fn (array $attributes): string => CarbonImmutable::parse((string) AcademicYear::query()->whereKey($attributes['academic_year_id'])->value('start_date'))->addDays(61)->toDateString(),
        ];
    }
}
