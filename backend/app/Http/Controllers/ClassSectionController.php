<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainConflict;
use App\Http\Requests\StoreClassSectionRequest;
use App\Http\Requests\UpdateClassSectionRequest;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\EducationalStage;
use App\Models\GradeLevel;
use App\Models\Room;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClassSectionController extends Controller
{
    public function index(Request $request, string $year): JsonResponse
    {
        $yearId = $this->recordId($year, 'The academic year was not found.');
        $this->findYear($yearId);
        $query = $this->yearSections($yearId);
        $filters = $this->listFilters($request);
        if ($filters['grade'] !== null) {
            $query->where('grade_level_id', $filters['grade']);
        }
        Keyset::apply($query, $filters['after'], 'public.class_sections', ['grade_level_id' => 'asc', 'section_code' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->sectionData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(string $year, string $section): JsonResponse
    {
        $yearId = $this->recordId($year, 'The academic year was not found.');
        $this->findYear($yearId);
        $sectionId = $this->recordId($section, 'The class section was not found in this academic year.');

        return $this->sectionResponse($this->sectionData($this->findSection($yearId, $sectionId)));
    }

    public function store(StoreClassSectionRequest $request, string $year): JsonResponse
    {
        $yearId = $this->recordId($year, 'The academic year was not found.');
        $attributes = $request->safe()->except(['grade_level_id', 'section_code']);
        $gradeId = $request->validated('grade_level_id');
        $code = $request->validated('section_code');

        $record = DB::transaction(function () use ($yearId, $gradeId, $code, $attributes): ClassSection {
            $this->lockWritableYear($yearId);
            [$stage, $grade] = $this->lockGradeParents($gradeId);
            $this->ensureWritableParents($stage, $grade, activating: true);

            $record = new ClassSection($attributes);
            $record->academic_year_id = $yearId;
            $record->grade_level_id = $grade->id;
            $record->section_code = $code;
            $record->is_active = true;
            $this->requireUsableRoom($record);
            $this->saveSection($record);

            return $record->refresh();
        });

        return $this->sectionResponse($this->sectionData($record), 201);
    }

    public function update(UpdateClassSectionRequest $request, string $year, string $section): JsonResponse
    {
        $yearId = $this->recordId($year, 'The academic year was not found.');
        $sectionId = $this->recordId($section, 'The class section was not found in this academic year.');
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($yearId, $sectionId, $attributes): ClassSection {
            $this->lockWritableYear($yearId);
            $gradeId = $this->findSection($yearId, $sectionId)->grade_level_id;
            [$stage, $grade] = $this->lockGradeParents($gradeId);
            $record = $this->findSection($yearId, $sectionId, lock: true);
            abort_if($record->grade_level_id !== $grade->id, 409, 'The class section parent changed. Retry the request.');
            $this->ensureWritableParents($stage, $grade, activating: ($attributes['is_active'] ?? null) === true);

            $record->fill($attributes);
            if ($record->isDirty()) {
                $this->requireUsableRoom($record);
                $this->checkDependencies($record);
                $this->saveSection($record);
            }

            return $record;
        });

        return $this->sectionResponse($this->sectionData($record));
    }

    private function lockWritableYear(int $yearId): void
    {
        // Take table locks before the lookups so NOWAIT also covers conflicts with table-level locks.
        DB::statement('LOCK TABLE public.academic_years, public.educational_stages, public.grade_levels IN ROW SHARE MODE NOWAIT');
        DB::statement('LOCK TABLE public.class_sections IN ROW EXCLUSIVE MODE NOWAIT');

        $year = $this->findYear($yearId, lock: true);
        abort_if($year->is_locked, 409, 'The academic year is locked.');
    }

    /** @return array{EducationalStage, GradeLevel} */
    private function lockGradeParents(int $gradeId): array
    {
        // The first read identifies the stage; only the locked grade determines ownership.
        $stageId = GradeLevel::query()->whereKey($gradeId)->value('educational_stage_id');
        abort_if($stageId === null, 404, 'The grade level was not found.');
        $stage = EducationalStage::query()->lock('for share nowait')->find($stageId);
        abort_if($stage === null, 404, 'The educational stage was not found.');
        $grade = GradeLevel::query()->lock('for share nowait')->find($gradeId);
        abort_if($grade === null, 404, 'The grade level was not found.');
        abort_if($grade->educational_stage_id !== $stage->id, 409, 'The grade level parent changed. Retry the request.');

        return [$stage, $grade];
    }

    private function ensureWritableParents(EducationalStage $stage, GradeLevel $grade, bool $activating): void
    {
        abort_unless(
            in_array($stage->code, EducationalStage::CODES, true),
            409,
            'Class sections cannot be written under an educational stage with an unmapped legacy code.',
        );
        if ($activating) {
            abort_unless($stage->is_active, 409, 'The educational stage is inactive.');
            abort_unless($grade->is_active, 409, 'The grade level is inactive.');
        }
    }

    private function checkDependencies(ClassSection $section): void
    {
        // Future dependent writers must lock year, stage, grade, then section and recheck their state.
        // Capacity checks require FOR UPDATE on the section; transfers must lock sections by ID after their parents.
        $enrollments = DB::table('public.student_enrollments')->where('class_section_id', $section->id);
        $activeEnrollments = (clone $enrollments)->where('status', 'active');

        if ($section->isDirty('is_active') && ! $section->is_active) {
            abort_if($activeEnrollments->exists(), 409, 'The class section has active student enrollments.');
            abort_if(
                DB::table('public.teacher_class_assignments')->where('class_section_id', $section->id)->where('is_active', true)->exists(),
                409,
                'The class section has active teacher assignments.',
            );
        }
        if ($section->isDirty('capacity') && $section->capacity !== null) {
            abort_if($activeEnrollments->count() > $section->capacity, 409, 'The capacity is below the active enrollment count.');
        }
        if ($section->isDirty('gender')) {
            abort_if($enrollments->exists(), 409, 'The class section gender cannot change after an enrollment exists.');
        }
    }

    /**
     * The optional grade filter and keyset cursor of the section list. Other parameters are rejected.
     *
     * @return array{grade: int|null, after: int|null}
     */
    private function listFilters(Request $request): array
    {
        $raw = (string) $request->server->get('QUERY_STRING', '');
        $result = ['grade' => null, 'after' => null];
        if ($raw === '') {
            return $result;
        }
        $seen = [];
        foreach (explode('&', $raw) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = urldecode($key);
            $value = urldecode($value);
            if (! in_array($key, ['grade_level_id', 'after_id'], true) || isset($seen[$key])) {
                throw ValidationException::withMessages(['grade_level_id' => 'Supply one positive grade level identifier.']);
            }
            $seen[$key] = true;
            if ($key === 'after_id') {
                $result['after'] = Keyset::cursor($value);

                continue;
            }
            if (! preg_match('/\A[0-9]+\z/', $value) || ($id = filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT)) === false) {
                throw ValidationException::withMessages(['grade_level_id' => 'Supply one positive grade level identifier.']);
            }
            $result['grade'] = $id;
        }

        return $result;
    }

    private function recordId(string $id, string $message): int
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404, $message);

        return $key;
    }

    private function findYear(int $id, bool $lock = false): AcademicYear
    {
        $query = AcademicYear::query();
        if ($lock) {
            $query->lock('for share nowait');
        }
        $year = $query->find($id);
        abort_if($year === null, 404, 'The academic year was not found.');

        return $year;
    }

    private function yearSections(int $year): Builder
    {
        return ClassSection::query()->where('academic_year_id', $year);
    }

    private function findSection(int $year, int $id, bool $lock = false): ClassSection
    {
        $query = $this->yearSections($year);
        if ($lock) {
            $query->lock('for update nowait');
        }
        $section = $query->find($id);
        abort_if($section === null, 404, 'The class section was not found in this academic year.');

        return $section;
    }

    /**
     * A section can only be placed in a room that exists and is in use.
     */
    private function requireUsableRoom(ClassSection $section): void
    {
        if ($section->room_id !== null && ($section->isDirty('room_id') || ! $section->exists)
            && ! Room::query()->whereKey($section->room_id)->where('is_active', true)->exists()) {
            throw new DomainConflict('The room is inactive or does not exist.');
        }
    }

    private function saveSection(ClassSection $section): void
    {
        abort_unless($section->save(), 500, 'The class sections are temporarily unavailable.');
    }

    private function sectionData(ClassSection $section): array
    {
        return [
            'id' => $section->id,
            'academic_year_id' => $section->academic_year_id,
            'grade_level_id' => $section->grade_level_id,
            'section_code' => $section->section_code,
            'name_ar' => $section->name_ar,
            'name_en' => $section->name_en,
            'capacity' => $section->capacity,
            'room_number' => $section->room_number,
            'room_id' => $section->room_id,
            'gender' => $section->gender,
            'is_active' => $section->is_active,
        ];
    }

    private function sectionResponse(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }
}
