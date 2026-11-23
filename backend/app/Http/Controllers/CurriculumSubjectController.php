<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCurriculumSubjectRequest;
use App\Http\Requests\UpdateCurriculumSubjectRequest;
use App\Models\AcademicYear;
use App\Models\CurriculumSubject;
use App\Models\EducationalStage;
use App\Models\GradeLevel;
use App\Models\Subject;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CurriculumSubjectController extends Controller
{
    public function index(Request $request, string $year, string $grade): JsonResponse
    {
        $yearId = $this->recordId($year);
        $gradeId = $this->recordId($grade);
        $this->findYear($yearId);
        $this->findGrade($gradeId);
        $query = $this->assignments($yearId, $gradeId);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.curriculum_subjects', ['id' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->assignmentData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(string $year, string $grade, string $assignment): JsonResponse
    {
        $record = $this->findAssignment(
            $this->assignments($this->recordId($year), $this->recordId($grade)),
            $this->recordId($assignment),
        );

        return $this->curriculumResponse($this->assignmentData($record));
    }

    public function store(StoreCurriculumSubjectRequest $request, string $year, string $grade): JsonResponse
    {
        $yearId = $this->recordId($year);
        $gradeId = $this->recordId($grade);
        $subjectId = $request->validated('subject_id');
        $attributes = $request->safe()->except(['subject_id']);

        $record = DB::transaction(function () use ($yearId, $gradeId, $subjectId, $attributes): CurriculumSubject {
            $this->lockWritableParents($yearId, $gradeId);
            $this->lockActiveSubject($subjectId);

            $record = new CurriculumSubject($attributes);
            $record->academic_year_id = $yearId;
            $record->grade_level_id = $gradeId;
            $record->subject_id = $subjectId;
            abort_unless($record->save(), 500);

            return $record->refresh();
        });

        return $this->curriculumResponse($this->assignmentData($record), 201);
    }

    public function update(UpdateCurriculumSubjectRequest $request, string $year, string $grade, string $assignment): JsonResponse
    {
        $yearId = $this->recordId($year);
        $gradeId = $this->recordId($grade);
        $id = $this->recordId($assignment);
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($yearId, $gradeId, $id, $attributes): CurriculumSubject {
            $this->lockWritableParents($yearId, $gradeId);
            $query = $this->assignments($yearId, $gradeId);
            $subjectId = (int) $this->findAssignment(clone $query, $id)->subject_id;
            $this->lockActiveSubject($subjectId);
            $record = $this->findAssignment($query->lock('for no key update nowait'), $id);
            $this->rejectConflictIf((int) $record->subject_id !== $subjectId, 'The curriculum assignment changed. Retry the request.');
            $record->fill($attributes);
            if ($record->isDirty()) {
                abort_unless($record->save(), 500);
            }

            return $record;
        });

        return $this->curriculumResponse($this->assignmentData($record));
    }

    private function lockWritableParents(int $yearId, int $gradeId): void
    {
        DB::statement('LOCK TABLE public.academic_years, public.educational_stages, public.grade_levels, public.subjects IN ROW SHARE MODE NOWAIT');
        DB::statement('LOCK TABLE public.curriculum_subjects IN ROW EXCLUSIVE MODE NOWAIT');
        $year = $this->findYear($yearId, lock: true);
        $this->rejectConflictIf($year->is_locked, 'The academic year is locked.');

        // Discover the stage before locking the grade, then verify ownership under both locks.
        $stageId = $this->findGrade($gradeId)->educational_stage_id;
        $stage = EducationalStage::query()->lock('for share nowait')->find($stageId);
        abort_if($stage === null, 404);
        $grade = $this->findGrade($gradeId, lock: true);
        $this->rejectConflictIf($grade->educational_stage_id !== $stageId, 'The grade level parent changed. Retry the request.');
        $this->rejectConflictIf(! $stage->is_active || ! in_array($stage->code, EducationalStage::CODES, true), 'The educational stage is not eligible for curriculum changes.');
        $this->rejectConflictIf(! $grade->is_active, 'The grade level is inactive.');
    }

    private function lockActiveSubject(int $id): void
    {
        $subject = Subject::query()->lock('for share nowait')->find($id);
        abort_if($subject === null, 404);
        $this->rejectConflictIf(! $subject->is_active, 'The subject is inactive.');
    }

    private function findYear(int $id, bool $lock = false): AcademicYear
    {
        $query = AcademicYear::query();
        if ($lock) {
            $query->lock('for share nowait');
        }
        $year = $query->find($id);
        abort_if($year === null, 404);

        return $year;
    }

    private function findGrade(int $id, bool $lock = false): GradeLevel
    {
        $query = GradeLevel::query();
        if ($lock) {
            $query->lock('for share nowait');
        }
        $grade = $query->find($id);
        abort_if($grade === null, 404);

        return $grade;
    }

    private function assignments(int $yearId, int $gradeId): Builder
    {
        return CurriculumSubject::query()->where('academic_year_id', $yearId)->where('grade_level_id', $gradeId);
    }

    private function findAssignment(Builder $query, int $id): CurriculumSubject
    {
        $record = $query->find($id);
        abort_if($record === null, 404);

        return $record;
    }

    private function recordId(string $id): int
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);

        return $key;
    }

    private function assignmentData(CurriculumSubject $record): array
    {
        return [
            'id' => $record->getKey(),
            'academic_year_id' => $record->academic_year_id,
            'grade_level_id' => $record->grade_level_id,
            'subject_id' => $record->subject_id,
            'weekly_periods' => $record->weekly_periods,
            'is_elective' => $record->is_elective,
        ];
    }

    private function curriculumResponse(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }

    private function rejectConflictIf(bool $condition, string $message): void
    {
        if ($condition) {
            abort(response()->json(['message' => $message], 409, ['Cache-Control' => 'no-store, private']));
        }
    }
}
