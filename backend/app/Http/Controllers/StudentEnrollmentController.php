<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StoreStudentEnrollmentRequest;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\EducationalStage;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StudentEnrollmentController extends Controller
{
    use RespondsWithJson;

    public function handlesContentionGenerically(): bool
    {
        return false;
    }

    public const DUPLICATE_MESSAGE = 'The student already has an enrollment in this academic year.';

    private const RESPONSE_FIELDS = [
        'id', 'student_id', 'academic_year_id', 'grade_level_id', 'class_section_id',
        'enrollment_date', 'end_date', 'enrollment_type', 'status',
    ];

    public function index(Request $request, string $year): JsonResponse
    {
        $this->findYear($year);
        $filters = $this->listQuery($request, [
            'status' => StudentEnrollment::STATUSES, 'enrollment_type' => StudentEnrollment::TYPES,
            'class_section_id' => 'id', 'grade_level_id' => 'id', 'student_id' => 'id',
        ]);
        $query = StudentEnrollment::query()->where('academic_year_id', $year)->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        foreach (['status', 'enrollment_type', 'class_section_id', 'grade_level_id', 'student_id'] as $column) {
            if ($filters[$column] !== null) {
                $query->where($column, $filters[$column]);
            }
        }

        $records = $query->get(self::RESPONSE_FIELDS);
        $page = $records->take(self::PAGE_SIZE);

        return $this->enrollmentResponse([
            'data' => $page->map($this->enrollmentData(...))->all(),
            'meta' => ['next_after_id' => $records->count() > self::PAGE_SIZE ? (string) $page->last()->getKey() : null],
        ]);
    }

    public function show(Request $request, string $year, string $enrollment): JsonResponse
    {
        abort_unless(StudentEnrollment::isValidIdentifier($year) && StudentEnrollment::isValidIdentifier($enrollment), 404);
        if ((string) $request->server->get('QUERY_STRING', '') !== '') {
            throw ValidationException::withMessages(['query' => 'This endpoint does not accept query parameters.']);
        }
        $record = StudentEnrollment::query()->where('academic_year_id', $year)->find($enrollment, self::RESPONSE_FIELDS);
        abort_if($record === null, 404);

        return $this->enrollmentResponse(['data' => $this->enrollmentData($record)]);
    }

    public function store(StoreStudentEnrollmentRequest $request, string $year): JsonResponse
    {
        abort_unless(StudentEnrollment::isValidIdentifier($year), 404);
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($year, $attributes): StudentEnrollment {
            $this->lockEnrollmentTables();
            $academicYear = $this->findYear($year, lock: true);
            $this->rejectConflictIf($academicYear->is_locked, 'The academic year is locked.');
            $section = $this->lockEligibleSection($year, $attributes['class_section_id']);
            $student = Student::query()->lock('for no key update nowait')->find($attributes['student_id']);
            abort_if($student === null, 404);
            $this->rejectConflictIf($student->status !== 'active', 'The student is not eligible for enrollment.');
            $this->validateEnrollmentDate($academicYear, $attributes['enrollment_date']);
            $this->ensureSectionAcceptsStudent($section, $student);

            $enrolled = StudentEnrollment::query()->where('student_id', $student->getKey())
                ->where('academic_year_id', $academicYear->getKey())->exists();
            $this->rejectConflictIf($enrolled, self::DUPLICATE_MESSAGE);

            $enrollment = new StudentEnrollment([
                'enrollment_date' => $attributes['enrollment_date'],
                'enrollment_type' => $attributes['enrollment_type'],
            ]);
            $enrollment->student_id = $student->getKey();
            $enrollment->academic_year_id = $academicYear->getKey();
            $enrollment->grade_level_id = $section->grade_level_id;
            $enrollment->class_section_id = $section->getKey();
            $enrollment->status = 'active';
            $enrollment->end_date = null;
            $enrollment->notes = null;
            abort_unless($enrollment->save(), 500);

            return $enrollment;
        });

        return $this->enrollmentResponse(['data' => $this->enrollmentData($record)], 201);
    }

    private function lockEnrollmentTables(): void
    {
        // The capacity query needs a fresh snapshot after taking the section lock.
        if (DB::scalar("select current_setting('transaction_isolation')") !== 'read committed') {
            throw new RuntimeException('Enrollment creation requires READ COMMITTED isolation.');
        }

        // Match Class Section PATCH, then acquire the remaining table locks before any row locks.
        DB::statement('LOCK TABLE public.academic_years, public.educational_stages, public.grade_levels IN ROW SHARE MODE NOWAIT');
        DB::statement('LOCK TABLE public.class_sections IN ROW EXCLUSIVE MODE NOWAIT');
        DB::statement('LOCK TABLE public.students IN ROW SHARE MODE NOWAIT');
        DB::statement('LOCK TABLE public.student_enrollments IN ROW EXCLUSIVE MODE NOWAIT');
    }

    private function findYear(string $id, bool $lock = false): AcademicYear
    {
        abort_unless(StudentEnrollment::isValidIdentifier($id), 404);
        $query = AcademicYear::query();
        if ($lock) {
            $query->lock('for share nowait');
        }
        $year = $query->find($id);
        abort_if($year === null, 404);

        return $year;
    }

    private function lockEligibleSection(string $year, string $id): ClassSection
    {
        $sections = ClassSection::query()->where('academic_year_id', $year);
        // These first reads only discover the parents, so the locks can be taken parent first.
        $gradeId = (clone $sections)->whereKey($id)->value('grade_level_id');
        abort_if($gradeId === null, 404);
        $stageId = GradeLevel::query()->whereKey($gradeId)->value('educational_stage_id');
        abort_if($stageId === null, 404);

        $stage = EducationalStage::query()->lock('for share nowait')->find($stageId);
        $grade = GradeLevel::query()->lock('for share nowait')->find($gradeId);
        $section = $sections->lock('for update nowait')->find($id);
        abort_if($stage === null || $grade === null || $section === null, 404);
        $this->rejectConflictIf(
            $grade->educational_stage_id !== $stage->getKey() || $section->grade_level_id !== $grade->getKey(),
            'The academic structure changed. Retry the enrollment.',
        );
        $this->rejectConflictIf(! in_array($stage->code, EducationalStage::CODES, true), 'The educational stage is not eligible for enrollment.');
        $this->rejectConflictIf(! $stage->is_active, 'The educational stage is inactive.');
        $this->rejectConflictIf(! $grade->is_active, 'The grade level is inactive.');
        $this->rejectConflictIf(! $section->is_active, 'The class section is inactive.');

        return $section;
    }

    private function validateEnrollmentDate(AcademicYear $year, string $date): void
    {
        if ($date < $year->start_date->format('Y-m-d') || $date > $year->end_date->format('Y-m-d')) {
            throw ValidationException::withMessages(['enrollment_date' => 'The enrollment date must be within the academic year.']);
        }
    }

    private function ensureSectionAcceptsStudent(ClassSection $section, Student $student): void
    {
        $eligible = match ($section->gender) {
            'boys' => $student->gender === 'male',
            'girls' => $student->gender === 'female',
            'mixed', null => true,
            default => false,
        };
        $this->rejectConflictIf(! $eligible, 'The student is not eligible for this class section.');

        if ($section->capacity !== null) {
            $active = StudentEnrollment::query()->where('class_section_id', $section->getKey())->where('status', 'active')->count();
            $this->rejectConflictIf($active >= $section->capacity, 'The class section has reached capacity.');
        }
    }

    private function afterId(Request $request): ?string
    {
        $query = $request->query->all();
        $raw = (string) $request->server->get('QUERY_STRING', '');
        if ($query === [] && $raw === '') {
            return null;
        }

        [$key, $value] = array_pad(explode('=', $raw, 2), 2, '');
        $value = ltrim(urldecode($value), '0');
        if (array_keys($query) !== ['after_id'] || urldecode($key) !== 'after_id' || str_contains($raw, '&')
            || ! StudentEnrollment::isValidIdentifier($value)) {
            throw ValidationException::withMessages(['after_id' => 'Supply one positive enrollment identifier within the bigint range.']);
        }

        return $value;
    }

    private function rejectConflictIf(bool $condition, string $message): void
    {
        if ($condition) {
            abort($this->enrollmentResponse(['message' => $message], 409));
        }
    }

    private function enrollmentData(StudentEnrollment $record): array
    {
        return $record->toApi();
    }

    private function enrollmentResponse(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store, private']);
    }
}
