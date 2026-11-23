<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StoreTeacherClassAssignmentRequest;
use App\Http\Requests\UpdateTeacherClassAssignmentRequest;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\CurriculumSubject;
use App\Models\EducationalStage;
use App\Models\GradeLevel;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherClassAssignment;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherClassAssignmentController extends Controller
{
    use RespondsWithJson;

    public function handlesContentionGenerically(): bool
    {
        return false;
    }

    public function index(Request $request, string $year, string $section): JsonResponse
    {
        $parent = $this->findSection($this->recordId($year), $this->recordId($section));
        $query = $this->assignments($parent);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.teacher_class_assignments', ['id' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->assignmentData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(string $year, string $section, string $assignment): JsonResponse
    {
        $parent = $this->findSection($this->recordId($year), $this->recordId($section));
        $record = $this->findAssignment($this->assignments($parent), $this->recordId($assignment));

        return $this->assignmentResponse($this->assignmentData($record));
    }

    public function store(StoreTeacherClassAssignmentRequest $request, string $year, string $section): JsonResponse
    {
        $yearId = $this->recordId($year);
        $sectionId = $this->recordId($section);
        $data = $request->validated();

        $record = DB::transaction(function () use ($yearId, $sectionId, $data): TeacherClassAssignment {
            [$stage, $grade, $section] = $this->lockSectionContext($yearId, $sectionId);
            $termId = $data['academic_term_id'] ?? null;
            $this->requireWritableTerm($yearId, $termId);
            $this->validateDates($data['start_date'], $data['end_date'] ?? null);
            $this->validateWithinCalendar($yearId, $termId, $data['start_date'], $data['end_date'] ?? null);
            $this->requireActiveContext($stage, $grade, $section, $data['subject_id'], $data['teacher_id']);

            $record = new TeacherClassAssignment(['end_date' => $data['end_date'] ?? null]);
            $record->academic_year_id = $yearId;
            $record->grade_level_id = $grade->getKey();
            $record->class_section_id = $sectionId;
            $record->subject_id = $data['subject_id'];
            $record->teacher_id = $data['teacher_id'];
            $record->academic_term_id = $termId;
            $record->role_in_class = $data['role_in_class'] ?? 'lead';
            $record->start_date = $data['start_date'];
            abort_unless($record->save(), 500);

            return $record->refresh();
        });

        return $this->assignmentResponse($this->assignmentData($record), 201);
    }

    public function update(UpdateTeacherClassAssignmentRequest $request, string $year, string $section, string $assignment): JsonResponse
    {
        $yearId = $this->recordId($year);
        $sectionId = $this->recordId($section);
        $id = $this->recordId($assignment);
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($yearId, $sectionId, $id, $attributes): TeacherClassAssignment {
            [$stage, $grade, $section] = $this->lockSectionContext($yearId, $sectionId);
            $record = $this->findAssignment($this->assignments($section)->lock('for no key update nowait'), $id);
            $wasActive = $record->is_active;
            $record->fill($attributes);
            if (! $record->isDirty()) {
                return $record;
            }

            $this->rejectConflictIf(! $wasActive, 'Inactive teacher assignments are historical records.');
            $this->requireWritableTerm($yearId, $record->academic_term_id);
            $this->validateDates($record->start_date->toDateString(), $record->end_date?->toDateString());
            $this->validateWithinCalendar($yearId, $record->academic_term_id, $record->start_date->toDateString(), $record->end_date?->toDateString());
            $this->rejectConflictIf($this->leavesLessonsUncovered($record), 'The change would leave scheduled lessons without a covering assignment.');
            if ($record->is_active) {
                $this->requireActiveContext($stage, $grade, $section, $record->subject_id, $record->teacher_id);
            }
            abort_unless($record->save(), 500);

            return $record;
        });

        return $this->assignmentResponse($this->assignmentData($record));
    }

    /** @return array{EducationalStage, GradeLevel, ClassSection} */
    private function lockSectionContext(int $yearId, int $sectionId): array
    {
        DB::statement('LOCK TABLE public.academic_years, public.educational_stages, public.grade_levels IN ROW SHARE MODE NOWAIT');
        DB::statement('LOCK TABLE public.class_sections IN ROW EXCLUSIVE MODE NOWAIT');
        DB::statement('LOCK TABLE public.academic_terms, public.subjects, public.curriculum_subjects, public.teachers IN ROW SHARE MODE NOWAIT');
        DB::statement('LOCK TABLE public.teacher_class_assignments IN ROW EXCLUSIVE MODE NOWAIT');

        $year = AcademicYear::query()->lock('for share nowait')->find($yearId);
        abort_if($year === null, 404);
        $this->rejectConflictIf($year->is_locked, 'The academic year is locked.');

        $gradeId = $this->findSection($yearId, $sectionId)->grade_level_id;
        $stageId = GradeLevel::query()->whereKey($gradeId)->value('educational_stage_id');
        $stage = EducationalStage::query()->lock('for share nowait')->find($stageId);
        $grade = GradeLevel::query()->lock('for share nowait')->find($gradeId);
        // Section deactivation locks this same row before checking active assignments.
        $section = $this->findSection($yearId, $sectionId, lock: true);
        abort_if($stage === null || $grade === null, 404);
        $this->rejectConflictIf(
            $grade->educational_stage_id !== (int) $stage->getKey() || $section->grade_level_id !== $gradeId,
            'The class section parent changed. Retry the request.',
        );

        return [$stage, $grade, $section];
    }

    private function requireWritableTerm(int $yearId, ?int $termId): void
    {
        if ($termId === null) {
            return;
        }

        $term = AcademicTerm::query()->where('academic_year_id', $yearId)->lock('for share nowait')->find($termId);
        abort_if($term === null, 404);
        $this->rejectConflictIf($term->is_locked, 'The academic term is locked.');
    }

    private function requireActiveContext(EducationalStage $stage, GradeLevel $grade, ClassSection $section, int $subjectId, int $teacherId): void
    {
        $this->rejectConflictIf(! $stage->is_active || ! in_array($stage->code, EducationalStage::CODES, true), 'The educational stage is not eligible for teacher assignments.');
        $this->rejectConflictIf(! $grade->is_active, 'The grade level is inactive.');
        $this->rejectConflictIf(! $section->is_active, 'The class section is inactive.');
        $subject = Subject::query()->lock('for share nowait')->find($subjectId);
        abort_if($subject === null, 404);
        $this->rejectConflictIf(! $subject->is_active, 'The subject is inactive.');
        $curriculum = CurriculumSubject::query()->where('academic_year_id', $section->academic_year_id)
            ->where('grade_level_id', $section->grade_level_id)->where('subject_id', $subjectId)->lock('for share nowait')->first(['id']);
        $this->rejectConflictIf($curriculum === null, 'The subject is not in the curriculum for this grade and academic year.');
        $teacher = Teacher::query()->lock('for share nowait')->find($teacherId);
        abort_if($teacher === null, 404);
        $this->rejectConflictIf(! $teacher->is_active, 'The teacher is inactive.');
    }

    private function validateDates(string $start, ?string $end): void
    {
        if ($end !== null && $end < $start) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date.']);
        }
    }

    /**
     * The assignment must lie inside its term, or inside its academic year when it spans the year.
     */
    private function validateWithinCalendar(int $yearId, ?int $termId, string $start, ?string $end): void
    {
        $bounds = $termId === null
            ? DB::table('public.academic_years')->where('id', $yearId)->first(['start_date', 'end_date'])
            : DB::table('public.academic_terms')->where('id', $termId)->where('academic_year_id', $yearId)->first(['start_date', 'end_date']);
        $scope = $termId === null ? 'academic year' : 'academic term';
        if ($bounds === null) {
            return;
        }
        if ($start < $bounds->start_date || $start > $bounds->end_date) {
            throw ValidationException::withMessages(['start_date' => "The start date must fall within the {$scope}."]);
        }
        if ($end !== null && $end > $bounds->end_date) {
            throw ValidationException::withMessages(['end_date' => "The end date must fall within the {$scope}."]);
        }
    }

    /**
     * Whether the changed assignment would stop covering a weekly lesson already scheduled on it.
     * The database trigger enforces the same rule. This check gives the caller a precise message first.
     */
    private function leavesLessonsUncovered(TeacherClassAssignment $record): bool
    {
        if (! $record->isDirty(['is_active', 'end_date'])) {
            return false;
        }
        $lessons = DB::table('public.weekly_timetable_entries as lesson')->where('lesson.teacher_class_assignment_id', $record->getKey());
        if (! $record->is_active) {
            return $lessons->exists();
        }
        if ($record->end_date === null) {
            return false;
        }

        return $lessons->whereRaw(
            '? < lesson.term_end_date - ((EXTRACT(ISODOW FROM lesson.term_end_date)::integer - lesson.weekday + 7) % 7)',
            [$record->end_date->toDateString()],
        )->exists();
    }

    public function forTeacher(Request $request, string $teacher): JsonResponse
    {
        $filters = $this->listQuery($request, ['academic_year_id' => 'id', 'is_active' => ['true', 'false']]);
        $this->identifier($teacher);
        abort_unless(Teacher::query()->whereKey($teacher)->exists(), 404);
        $query = TeacherClassAssignment::query()->where('teacher_id', $teacher)->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        if ($filters['academic_year_id'] !== null) {
            $query->where('academic_year_id', $filters['academic_year_id']);
        }
        if ($filters['is_active'] !== null) {
            $query->where('is_active', $filters['is_active'] === 'true');
        }

        return $this->page($query->get(), $this->assignmentData(...));
    }

    private function findSection(int $year, int $id, bool $lock = false): ClassSection
    {
        $query = ClassSection::query()->where('academic_year_id', $year);
        if ($lock) {
            $query->lock('for update nowait');
        }
        $section = $query->find($id);
        abort_if($section === null, 404);

        return $section;
    }

    private function assignments(ClassSection $section): Builder
    {
        return TeacherClassAssignment::query()->where('academic_year_id', $section->academic_year_id)
            ->where('grade_level_id', $section->grade_level_id)->where('class_section_id', $section->getKey());
    }

    private function findAssignment(Builder $query, int $id): TeacherClassAssignment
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

    private function assignmentData(TeacherClassAssignment $record): array
    {
        return [
            'id' => $record->getKey(),
            'academic_year_id' => $record->academic_year_id,
            'grade_level_id' => $record->grade_level_id,
            'class_section_id' => $record->class_section_id,
            'subject_id' => $record->subject_id,
            'teacher_id' => $record->teacher_id,
            'academic_term_id' => $record->academic_term_id,
            'role_in_class' => $record->role_in_class,
            'start_date' => $record->start_date->toDateString(),
            'end_date' => $record->end_date?->toDateString(),
            'is_active' => $record->is_active,
        ];
    }

    private function assignmentResponse(array $data, int $status = 200): JsonResponse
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
