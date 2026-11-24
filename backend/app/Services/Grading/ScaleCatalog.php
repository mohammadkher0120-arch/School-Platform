<?php

namespace App\Services\Grading;

use App\Exceptions\DomainConflict;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Reads a grading scale as a frozen array and maps percentages to its bands.
 * A scale is usable only when its bands cover 0 to 100 without gaps, in steps of 0.01.
 */
class ScaleCatalog
{
    /**
     * @return array{id: int, pass_percentage: string, bands: list<array{label: string, name_ar: string|null, name_en: string|null, min: string, max: string, grade_point: string|null}>}
     */
    public function snapshot(?int $scaleId): array
    {
        $scale = DB::table('public.grading_scales')->when(
            $scaleId === null,
            fn ($query) => $query->where('is_default', true),
            fn ($query) => $query->where('id', $scaleId),
        )->first();
        if ($scale === null) {
            throw new DomainConflict($scaleId === null ? 'No default grading scale is configured.' : 'The grading scale does not exist.');
        }
        if (! $scale->is_active) {
            throw new DomainConflict('The grading scale is inactive.');
        }
        $bands = DB::table('public.grading_scale_bands')->where('grading_scale_id', $scale->id)->orderBy('min_percentage')->get()->map(fn (object $band): array => [
            'label' => $band->label, 'name_ar' => $band->name_ar, 'name_en' => $band->name_en,
            'min' => $band->min_percentage, 'max' => $band->max_percentage, 'grade_point' => $band->grade_point,
        ])->all();
        $this->assertComplete($bands);

        return ['id' => (int) $scale->id, 'pass_percentage' => $scale->pass_percentage, 'bands' => $bands];
    }

    /**
     * @param  list<array{min: string, max: string}>  $bands
     */
    public function assertComplete(array $bands): void
    {
        $expected = BigDecimal::of('0.00');
        foreach ($bands as $band) {
            if (! BigDecimal::of($band['min'])->isEqualTo($expected)) {
                throw new DomainConflict('The grading scale bands must cover 0 to 100 without gaps.');
            }
            $expected = BigDecimal::of($band['max'])->plus('0.01');
        }
        if ($bands === [] || ! $expected->isEqualTo('100.01')) {
            throw new DomainConflict('The grading scale bands must cover 0 to 100 without gaps.');
        }
    }

    /**
     * The band for a percentage, compared at two decimals, the precision of the band limits.
     *
     * @param  list<array{label: string, min: string, max: string}>  $bands
     */
    public function bandFor(array $bands, BigDecimal $percentage): ?array
    {
        $value = $percentage->toScale(2, RoundingMode::HalfUp);
        foreach ($bands as $band) {
            if ($value->isGreaterThanOrEqualTo($band['min']) && $value->isLessThanOrEqualTo($band['max'])) {
                return $band;
            }
        }

        return null;
    }
}
