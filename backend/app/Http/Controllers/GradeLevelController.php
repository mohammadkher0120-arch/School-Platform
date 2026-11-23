<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGradeLevelRequest;
use App\Http\Requests\UpdateGradeLevelRequest;
use App\Models\EducationalStage;
use App\Models\GradeLevel;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GradeLevelController extends Controller
{
    public function index(Request $request, string $stage): JsonResponse
    {
        $parent = $this->findStage($stage);
        $query = $this->stageGrades($parent);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.grade_levels', ['level_order' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->gradeData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(string $stage, string $grade): JsonResponse
    {
        $record = $this->findGrade($this->findStage($stage), $grade);

        return $this->gradeResponse($this->gradeData($record));
    }

    public function store(StoreGradeLevelRequest $request, string $stage): JsonResponse
    {
        $attributes = $request->safe()->except(['code']);
        $code = $request->validated('code');

        $record = DB::transaction(function () use ($stage, $attributes, $code): GradeLevel {
            $parent = $this->findStage($stage, lock: true);
            $this->ensureWritableStage($parent);
            abort_unless($parent->is_active, 409, 'The educational stage is inactive.');

            DB::statement('LOCK TABLE public.grade_levels IN ROW EXCLUSIVE MODE NOWAIT');
            $record = new GradeLevel($attributes);
            $record->educational_stage_id = $parent->id;
            $record->code = $code;
            $record->is_active = true;
            $this->saveGrade($record);

            return $record->refresh();
        });

        return $this->gradeResponse($this->gradeData($record), 201);
    }

    public function update(UpdateGradeLevelRequest $request, string $stage, string $grade): JsonResponse
    {
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($stage, $grade, $attributes): GradeLevel {
            $parent = $this->findStage($stage, lock: true);
            $record = $this->findGrade($parent, $grade, lock: true);
            $this->ensureWritableStage($parent);
            abort_if(($attributes['is_active'] ?? null) === true && ! $parent->is_active, 409, 'The educational stage is inactive.');

            $record->fill($attributes);
            if ($record->isDirty('is_active') && ! $record->is_active) {
                // Future section and enrollment writers must lock stage, then grade, and recheck both flags.
                $activeEnrollment = DB::table('public.student_enrollments')
                    ->where('grade_level_id', $record->id)->where('status', 'active')->exists();
                abort_if($activeEnrollment, 409, 'The grade level has active student enrollments.');
            }

            if ($record->isDirty()) {
                $this->saveGrade($record);
            }

            return $record;
        });

        return $this->gradeResponse($this->gradeData($record));
    }

    private function findStage(string $id, bool $lock = false): EducationalStage
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404, 'The educational stage was not found.');

        $query = EducationalStage::query();
        if ($lock) {
            // SELECT NOWAIT only covers row locks, so take the required table lock explicitly.
            DB::statement('LOCK TABLE public.educational_stages IN ROW SHARE MODE NOWAIT');
            $query->lock('for share nowait');
        }

        $stage = $query->find($key);
        abort_if($stage === null, 404, 'The educational stage was not found.');

        return $stage;
    }

    private function findGrade(EducationalStage $stage, string $id, bool $lock = false): GradeLevel
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404, 'The grade level was not found in this educational stage.');

        $query = $this->stageGrades($stage);
        if ($lock) {
            DB::statement('LOCK TABLE public.grade_levels IN ROW EXCLUSIVE MODE NOWAIT');
            $query->lock('for update nowait');
        }

        $grade = $query->find($key);
        abort_if($grade === null, 404, 'The grade level was not found in this educational stage.');

        return $grade;
    }

    private function stageGrades(EducationalStage $stage): Builder
    {
        return GradeLevel::query()->where('educational_stage_id', $stage->id);
    }

    private function ensureWritableStage(EducationalStage $stage): void
    {
        abort_unless(
            in_array($stage->code, EducationalStage::CODES, true),
            409,
            'Grade levels cannot be written under an educational stage with an unmapped legacy code.',
        );
    }

    private function saveGrade(GradeLevel $grade): void
    {
        abort_unless($grade->save(), 500, 'The grade levels are temporarily unavailable.');
    }

    private function gradeData(GradeLevel $grade): array
    {
        return [
            'id' => $grade->id,
            'educational_stage_id' => $grade->educational_stage_id,
            'code' => $grade->code,
            'name_ar' => $grade->name_ar,
            'name_en' => $grade->name_en,
            'level_order' => $grade->level_order,
            'is_active' => $grade->is_active,
        ];
    }

    private function gradeResponse(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }
}
