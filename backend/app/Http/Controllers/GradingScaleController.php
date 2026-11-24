<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\ReplaceGradingBandsRequest;
use App\Http\Requests\StoreGradingScaleRequest;
use App\Http\Requests\UpdateGradingScaleRequest;
use App\Models\GradingScale;
use App\Services\Grading\ScaleCatalog;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grading scales: the grade bands of a school and the pass percentage.
 * Exactly one active scale is the default. A scale is only usable for results when its bands cover 0 to 100.
 */
class GradingScaleController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly ScaleCatalog $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, ['is_active' => ['true', 'false']]);
        $query = GradingScale::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        if ($filters['is_active'] !== null) {
            $query->where('is_active', $filters['is_active'] === 'true');
        }

        return $this->page($query->get(), fn (GradingScale $scale): array => $this->present($scale));
    }

    public function show(string $scale): JsonResponse
    {
        return $this->respond($this->present($this->find($scale), withBands: true));
    }

    public function store(StoreGradingScaleRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $scale = DB::transaction(function () use ($attributes): GradingScale {
            $scale = new GradingScale(array_intersect_key($attributes, array_flip(['name_ar', 'name_en', 'pass_percentage'])));
            $scale->code = $attributes['code'];
            $scale->is_default = false;
            $scale->save();
            if (isset($attributes['bands'])) {
                $this->writeBands($scale, $attributes['bands']);
            }
            if (($attributes['is_default'] ?? false) === true) {
                $this->makeDefault($scale);
            }

            return $scale->refresh();
        });

        return $this->respond($this->present($scale, withBands: true), 201);
    }

    public function update(UpdateGradingScaleRequest $request, string $scale): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($attributes, $scale): GradingScale {
            $record = $this->find($scale, lock: true);
            $makeDefault = ($attributes['is_default'] ?? null) === true;
            unset($attributes['is_default']);
            $record->fill($attributes);
            if ($record->isDirty('is_active') && ! $record->is_active && $record->is_default) {
                $this->conflict('The default grading scale cannot be deactivated. Choose another default first.');
            }
            if ($makeDefault) {
                $this->makeDefault($record);
            }
            if ($record->isDirty()) {
                $record->save();
            }

            return $record->refresh();
        });

        return $this->respond($this->present($record, withBands: true));
    }

    public function replaceBands(ReplaceGradingBandsRequest $request, string $scale): JsonResponse
    {
        $bands = $request->validated('bands');
        $record = DB::transaction(function () use ($bands, $scale): GradingScale {
            $record = $this->find($scale, lock: true);
            $this->writeBands($record, $bands);
            if ($record->is_default) {
                $this->catalog->assertComplete(array_map(fn (array $band): array => ['min' => $band['min_percentage'], 'max' => $band['max_percentage']], $this->sorted($bands)));
            }

            return $record;
        });

        return $this->respond($this->present($record, withBands: true));
    }

    /**
     * @param  list<array<string, mixed>>  $bands
     */
    private function writeBands(GradingScale $scale, array $bands): void
    {
        DB::table('public.grading_scale_bands')->where('grading_scale_id', $scale->getKey())->delete();
        foreach ($bands as $band) {
            if (BigDecimal::of($band['min_percentage'])->isGreaterThan($band['max_percentage'])) {
                throw ValidationException::withMessages(['bands' => 'The minimum percentage of a band cannot exceed its maximum.']);
            }
            DB::table('public.grading_scale_bands')->insert([
                'grading_scale_id' => $scale->getKey(), 'label' => $band['label'], 'name_ar' => $band['name_ar'] ?? null, 'name_en' => $band['name_en'] ?? null,
                'min_percentage' => $band['min_percentage'], 'max_percentage' => $band['max_percentage'], 'grade_point' => $band['grade_point'] ?? null,
            ]);
        }
    }

    /**
     * Only a complete, active scale can become the default.
     */
    private function makeDefault(GradingScale $scale): void
    {
        if (! $scale->is_active) {
            $this->conflict('An inactive grading scale cannot be the default.');
        }
        $this->catalog->assertComplete(DB::table('public.grading_scale_bands')->where('grading_scale_id', $scale->getKey())->orderBy('min_percentage')
            ->get()->map(fn (object $band): array => ['min' => $band->min_percentage, 'max' => $band->max_percentage])->all());
        DB::table('public.grading_scales')->where('is_default', true)->where('id', '<>', $scale->getKey())->update(['is_default' => false]);
        $scale->is_default = true;
        $scale->save();
    }

    /**
     * @param  list<array<string, mixed>>  $bands
     * @return list<array<string, mixed>>
     */
    private function sorted(array $bands): array
    {
        usort($bands, fn (array $a, array $b): int => BigDecimal::of($a['min_percentage'])->compareTo($b['min_percentage']));

        return $bands;
    }

    private function find(string $id, bool $lock = false): GradingScale
    {
        $this->identifier($id);
        $query = GradingScale::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        $record = $query->find($id);
        abort_if($record === null, 404);

        return $record;
    }

    private function present(GradingScale $scale, bool $withBands = false): array
    {
        $data = [
            'id' => (string) $scale->getKey(), 'code' => $scale->code, 'name_ar' => $scale->name_ar, 'name_en' => $scale->name_en,
            'pass_percentage' => $scale->pass_percentage, 'is_default' => $scale->is_default, 'is_active' => $scale->is_active,
        ];
        if ($withBands) {
            $data['bands'] = $scale->bands()->orderBy('min_percentage')->get()->map(fn ($band): array => [
                'id' => (string) $band->getKey(), 'label' => $band->label, 'name_ar' => $band->name_ar, 'name_en' => $band->name_en,
                'min_percentage' => $band->min_percentage, 'max_percentage' => $band->max_percentage, 'grade_point' => $band->grade_point,
            ])->all();
        }

        return $data;
    }
}
