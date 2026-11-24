<?php

namespace App\Http\Controllers;

use App\Http\Requests\SetLockRequest;
use App\Http\Requests\StoreAcademicYearRequest;
use App\Http\Requests\UpdateAcademicYearRequest;
use App\Models\AcademicYear;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicYearController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AcademicYear::query();
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.academic_years', ['start_date' => 'desc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->yearData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(string $id): JsonResponse
    {
        return $this->yearResponse($this->yearData($this->findYear($id)));
    }

    public function store(StoreAcademicYearRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $this->validateRange($attributes['start_date'], $attributes['end_date']);

        $year = DB::transaction(fn (): AcademicYear => AcademicYear::query()->create($attributes)->refresh());

        return $this->yearResponse($this->yearData($year), 201);
    }

    public function update(UpdateAcademicYearRequest $request, string $id): JsonResponse
    {
        $attributes = $request->validated();

        $year = DB::transaction(function () use ($attributes, $id): AcademicYear {
            $year = $this->findYear($id, lock: true);
            abort_if($year->is_locked, 409, 'The academic year is locked.');

            $year->fill($attributes);
            $this->validateRange($year->start_date->toDateString(), $year->end_date->toDateString());

            if ($year->isDirty(['start_date', 'end_date'])) {
                // The year row lock also conflicts with foreign-key checks by concurrent inserts.
                foreach (['academic_terms', 'class_sections', 'curriculum_subjects'] as $table) {
                    abort_if(
                        DB::table('public.'.$table)->where('academic_year_id', $year->id)->exists(),
                        409,
                        'The academic year dates cannot change while related records exist.',
                    );
                }
            }

            if ($year->isDirty() && ! $year->save()) {
                abort(500, 'The academic years are temporarily unavailable.');
            }

            return $year;
        });

        return $this->yearResponse($this->yearData($year));
    }

    public function setCurrent(Request $request, string $id): JsonResponse
    {
        if ($request->getContent() !== '' || $request->all() !== []) {
            throw ValidationException::withMessages(['payload' => 'Current-year selection takes only the year ID in the path.']);
        }

        $year = DB::transaction(function () use ($id): AcademicYear {
            // EXCLUSIVE conflicts with the SHARE UPDATE EXCLUSIVE lock autovacuum holds, so NOWAIT would fail spuriously.
            // Wait briefly instead. A timeout raises the same 55P03 state and answers 409.
            DB::statement("SET LOCAL lock_timeout = '2s'");
            DB::statement('LOCK TABLE public.academic_years IN EXCLUSIVE MODE');
            $year = $this->findYear($id);

            if ($year->is_current) {
                return $year;
            }

            abort_if($year->is_locked, 409, 'A locked academic year cannot be selected as current.');
            AcademicYear::query()->where('is_current', true)->update(['is_current' => false]);

            $year->is_current = true;
            abort_unless($year->save(), 500, 'The academic years are temporarily unavailable.');

            return $year;
        });

        return $this->yearResponse($this->yearData($year));
    }

    public function setLocked(SetLockRequest $request, string $id): JsonResponse
    {
        $locked = $request->validated('is_locked');

        $year = DB::transaction(function () use ($id, $locked): AcademicYear {
            $year = $this->findYear($id, lock: true);
            if ($year->is_locked !== $locked) {
                $year->is_locked = $locked;
                abort_unless($year->save(), 500, 'The academic years are temporarily unavailable.');
            }

            return $year;
        });

        return $this->yearResponse($this->yearData($year));
    }

    private function findYear(string $id, bool $lock = false): AcademicYear
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404, 'The academic year was not found.');

        $query = AcademicYear::query();
        if ($lock) {
            $query->lockForUpdate();
        }

        $year = $query->find($key);
        abort_if($year === null, 404, 'The academic year was not found.');

        return $year;
    }

    private function validateRange(string $start, string $end): void
    {
        if ($end <= $start) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be later than the start date.']);
        }
    }

    private function yearData(AcademicYear $year): array
    {
        return [
            'id' => $year->id,
            'name' => $year->name,
            'start_date' => $year->start_date->toDateString(),
            'end_date' => $year->end_date->toDateString(),
            'is_current' => $year->is_current,
            'is_locked' => $year->is_locked,
        ];
    }

    private function yearResponse(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }
}
