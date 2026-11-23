<?php

namespace App\Http\Controllers;

use App\Http\Requests\SetLockRequest;
use App\Http\Requests\StoreAcademicTermRequest;
use App\Http\Requests\UpdateAcademicTermRequest;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Services\SchoolSettings;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicTermController extends Controller
{
    public function index(Request $request, string $year): JsonResponse
    {
        $parent = $this->findYear($year);
        $query = $this->yearTerms($parent);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.academic_terms', ['term_order' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->termData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(string $year, string $term): JsonResponse
    {
        $record = $this->findTerm($this->findYear($year), $term);

        return $this->termResponse($this->termData($record));
    }

    public function store(StoreAcademicTermRequest $request, SchoolSettings $settings, string $year): JsonResponse
    {
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($year, $attributes, $settings): AcademicTerm {
            $parent = $this->findYear($year, lock: true);
            abort_if($parent->is_locked, 409, 'The academic year is locked.');
            // The year row lock serializes concurrent creations, so the count below cannot be raced past.
            $limit = $settings->termsCount();
            abort_if(
                $limit !== null && $this->yearTerms($parent)->count() >= $limit,
                409,
                'The academic year already has the configured number of terms.',
            );
            $this->validateDates($parent, $attributes['start_date'], $attributes['end_date']);

            $term = new AcademicTerm($attributes);
            $term->academic_year_id = $parent->id;
            $this->saveTerm($term);

            return $term->refresh();
        });

        return $this->termResponse($this->termData($record), 201);
    }

    public function update(UpdateAcademicTermRequest $request, string $year, string $term): JsonResponse
    {
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($year, $term, $attributes): AcademicTerm {
            $parent = $this->findYear($year, lock: true);
            $record = $this->findTerm($parent, $term, lock: true);
            abort_if($parent->is_locked, 409, 'The academic year is locked.');
            abort_if($record->is_locked, 409, 'The academic term is locked.');

            $record->fill($attributes);
            $this->validateDates($parent, $record->start_date->toDateString(), $record->end_date->toDateString());

            // The term lock also conflicts with foreign-key checks for new term assignments.
            if ($record->isDirty(['start_date', 'end_date']) && DB::table('public.teacher_class_assignments')
                ->where('academic_year_id', $parent->id)->where('academic_term_id', $record->id)->exists()) {
                abort(409, 'The academic term dates cannot change while teacher assignments exist.');
            }

            if ($record->isDirty()) {
                $this->saveTerm($record);
            }

            return $record;
        });

        return $this->termResponse($this->termData($record));
    }

    public function setCurrent(Request $request, string $year, string $term): JsonResponse
    {
        if ($request->getContent() !== '' || $request->all() !== []) {
            throw ValidationException::withMessages(['payload' => 'Current-term selection takes only the year and term IDs in the path.']);
        }

        $record = DB::transaction(function () use ($year, $term): AcademicTerm {
            // NOWAIT on SELECT applies only to row locks. Acquire its table lock explicitly.
            DB::statement('LOCK TABLE public.academic_years IN ROW SHARE MODE NOWAIT');
            $parent = $this->findYear($year, lock: true);
            $key = $this->recordId($term, 'The academic term was not found in this year.');
            DB::statement('LOCK TABLE public.academic_terms IN ROW EXCLUSIVE MODE NOWAIT');
            $terms = $this->yearTerms($parent)->where(fn (Builder $query) => $query->where('id', $key)->orWhere('is_current', true))
                ->orderBy('id')->lock('for update nowait')->get();

            $target = $terms->firstWhere('id', $key);
            abort_if($target === null, 404, 'The academic term was not found in this year.');
            if ($target->is_current) {
                return $target;
            }

            abort_if($parent->is_locked, 409, 'The academic year is locked.');
            abort_if($target->is_locked, 409, 'A locked academic term cannot be selected as current.');

            $previous = $terms->firstWhere('is_current', true);
            if ($previous !== null) {
                $previous->is_current = false;
                $this->saveTerm($previous);
            }

            $target->is_current = true;
            $this->saveTerm($target);

            return $target;
        });

        return $this->termResponse($this->termData($record));
    }

    public function setLocked(SetLockRequest $request, string $year, string $term): JsonResponse
    {
        $locked = $request->validated('is_locked');

        $record = DB::transaction(function () use ($year, $term, $locked): AcademicTerm {
            $parent = $this->findYear($year, lock: true);
            $record = $this->findTerm($parent, $term, lock: true);
            if ($record->is_locked !== $locked) {
                // A locked year keeps its terms frozen. Unlock the year first to change them.
                abort_if($parent->is_locked && ! $locked, 409, 'The academic year is locked.');
                $record->is_locked = $locked;
                $this->saveTerm($record);
            }

            return $record;
        });

        return $this->termResponse($this->termData($record));
    }

    private function findYear(string $id, bool $lock = false): AcademicYear
    {
        $key = $this->recordId($id, 'The academic year was not found.');
        $query = AcademicYear::query();
        if ($lock) {
            $query->lock('for update nowait');
        }

        $year = $query->find($key);
        abort_if($year === null, 404, 'The academic year was not found.');

        return $year;
    }

    private function findTerm(AcademicYear $year, string $id, bool $lock = false): AcademicTerm
    {
        $key = $this->recordId($id, 'The academic term was not found in this year.');
        $query = $this->yearTerms($year);
        if ($lock) {
            $query->lock('for update nowait');
        }

        $term = $query->find($key);
        abort_if($term === null, 404, 'The academic term was not found in this year.');

        return $term;
    }

    private function recordId(string $id, string $message): int
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404, $message);

        return $key;
    }

    private function yearTerms(AcademicYear $year): Builder
    {
        return AcademicTerm::query()->where('academic_year_id', $year->id);
    }

    private function validateDates(AcademicYear $year, string $start, string $end): void
    {
        if ($end <= $start) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be later than the start date.']);
        }
        if ($start < $year->start_date->toDateString()) {
            throw ValidationException::withMessages(['start_date' => 'The start date cannot precede the academic year.']);
        }
        if ($end > $year->end_date->toDateString()) {
            throw ValidationException::withMessages(['end_date' => 'The end date cannot follow the academic year.']);
        }
    }

    private function saveTerm(AcademicTerm $term): void
    {
        abort_unless($term->save(), 500, 'The academic terms are temporarily unavailable.');
    }

    private function termData(AcademicTerm $term): array
    {
        return [
            'id' => $term->id,
            'academic_year_id' => $term->academic_year_id,
            'name_ar' => $term->name_ar,
            'name_en' => $term->name_en,
            'term_order' => $term->term_order,
            'start_date' => $term->start_date->toDateString(),
            'end_date' => $term->end_date->toDateString(),
            'is_current' => $term->is_current,
            'is_locked' => $term->is_locked,
        ];
    }

    private function termResponse(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }
}
