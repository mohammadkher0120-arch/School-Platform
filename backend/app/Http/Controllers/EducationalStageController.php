<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEducationalStageRequest;
use App\Http\Requests\UpdateEducationalStageRequest;
use App\Models\EducationalStage;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EducationalStageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = EducationalStage::query();
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.educational_stages', ['display_order' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->stageData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(string $id): JsonResponse
    {
        return $this->stageResponse($this->stageData($this->findStage($id)));
    }

    public function store(StoreEducationalStageRequest $request): JsonResponse
    {
        $stage = new EducationalStage($request->safe()->except(['code']));
        $stage->code = $request->validated('code');
        $stage->is_active = true;

        DB::transaction(function () use ($stage): void {
            // Without an approved mapping, a legacy code could represent the same educational level.
            abort_if(
                EducationalStage::query()->whereNotIn('code', EducationalStage::CODES)->exists(),
                409,
                'Existing legacy stage codes must be resolved before creating a stage.',
            );
            abort_unless($stage->save(), 500, 'The educational stages are temporarily unavailable.');
            $stage->refresh();
        });

        return $this->stageResponse($this->stageData($stage), 201);
    }

    public function update(UpdateEducationalStageRequest $request, string $id): JsonResponse
    {
        $attributes = $request->validated();

        $stage = DB::transaction(function () use ($attributes, $id): EducationalStage {
            $stage = $this->findStage($id, lock: true);
            abort_unless(
                in_array($stage->code, EducationalStage::CODES, true),
                409,
                'An educational stage with an unmapped legacy code cannot be changed.',
            );
            $stage->fill($attributes);

            if ($stage->isDirty('is_active') && ! $stage->is_active) {
                // Enrollment writers must also lock and check the stage to serialize with this check.
                abort_if($this->hasActiveEnrollments($stage), 409, 'The educational stage has active student enrollments.');
            }

            if ($stage->isDirty()) {
                abort_unless($stage->save(), 500, 'The educational stages are temporarily unavailable.');
            }

            return $stage;
        });

        return $this->stageResponse($this->stageData($stage));
    }

    private function findStage(string $id, bool $lock = false): EducationalStage
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404, 'The educational stage was not found.');

        $query = EducationalStage::query();
        if ($lock) {
            // The SELECT's NOWAIT applies to row locks only.
            DB::statement('LOCK TABLE public.educational_stages IN ROW EXCLUSIVE MODE NOWAIT');
            $query->lock('for update nowait');
        }

        $stage = $query->find($key);
        abort_if($stage === null, 404, 'The educational stage was not found.');

        return $stage;
    }

    private function hasActiveEnrollments(EducationalStage $stage): bool
    {
        return DB::table('public.grade_levels as grade')
            ->join('public.class_sections as section', 'section.grade_level_id', '=', 'grade.id')
            ->join('public.student_enrollments as enrollment', 'enrollment.class_section_id', '=', 'section.id')
            ->where('grade.educational_stage_id', $stage->id)
            ->where('enrollment.status', 'active')
            ->exists();
    }

    private function stageData(EducationalStage $stage): array
    {
        return [
            'id' => $stage->id,
            'code' => $stage->code,
            'name_ar' => $stage->name_ar,
            'name_en' => $stage->name_en,
            'display_order' => $stage->display_order,
            'is_active' => $stage->is_active,
        ];
    }

    private function stageResponse(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }
}
