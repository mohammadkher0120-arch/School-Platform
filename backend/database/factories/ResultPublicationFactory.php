<?php

namespace Database\Factories;

use App\Models\AcademicTerm;
use App\Models\ClassSection;
use App\Models\GradingScale;
use App\Models\ResultPublication;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultPublication>
 */
class ResultPublicationFactory extends Factory
{
    protected $model = ResultPublication::class;

    public function definition(): array
    {
        return [
            'class_section_id' => ClassSection::factory(),
            'academic_year_id' => fn (array $a): int => ClassSection::query()->whereKey($a['class_section_id'])->value('academic_year_id'),
            'academic_term_id' => fn (array $a): int => AcademicTerm::factory()->create(['academic_year_id' => $a['academic_year_id']])->getKey(),
            'kind' => 'term',
            'version' => 1,
            'status' => 'published',
            'grading_scale_id' => GradingScale::factory(),
            'scale_snapshot' => fn (array $a): array => ['id' => $a['grading_scale_id'], 'pass_percentage' => '50.00', 'bands' => []],
            'pass_percentage' => '50.00',
            'students_count' => 0,
            'published_by_user_id' => User::factory(),
        ];
    }
}
