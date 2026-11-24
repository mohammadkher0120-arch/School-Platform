<?php

namespace Database\Factories;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicTerm>
 */
class AcademicTermFactory extends Factory
{
    protected $model = AcademicTerm::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'name_ar' => 'الفصل '.fake()->unique()->numerify('####'),
            'name_en' => 'Term '.fake()->unique()->numerify('####'),
            'term_order' => 1,
            'start_date' => fn (array $attributes): string => self::window($attributes)[0],
            'end_date' => fn (array $attributes): string => self::window($attributes)[1],
            'is_current' => false,
            'is_locked' => false,
        ];
    }

    /**
     * Term 1 is the first 137 days of the year. Later terms follow it in blocks of 30 days, so terms never overlap.
     *
     * @return array{0: string, 1: string}
     */
    public static function window(array $attributes): array
    {
        $yearStart = CarbonImmutable::parse((string) AcademicYear::query()->whereKey($attributes['academic_year_id'])->value('start_date'));
        $order = (int) $attributes['term_order'];
        $start = $order === 1 ? $yearStart : $yearStart->addDays(137 + ($order - 2) * 30);
        $end = $order === 1 ? $yearStart->addDays(136) : $start->addDays(29);

        return [$start->toDateString(), $end->toDateString()];
    }

    public function order(int $order): static
    {
        return $this->state(['term_order' => $order]);
    }
}
