<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudentSectionTransferRequest;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\EducationalStage;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentSectionTransfer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StudentSectionTransferController extends Controller
{
    public const DUPLICATE_MESSAGE = 'The transfer conflicts with an existing enrollment or transfer.';

    public function store(StoreStudentSectionTransferRequest $request, string $year, string $enrollment): JsonResponse
    {
        abort_unless(StudentEnrollment::isValidIdentifier($year) && StudentEnrollment::isValidIdentifier($enrollment), 404);
        $attributes = $request->validated();
        $actorId = $request->user('web')->getAuthIdentifier();

        $transfer = DB::transaction(function () use ($year, $enrollment, $attributes, $actorId): StudentSectionTransfer {
            $this->lockTransferTables();
            $academicYear = AcademicYear::query()->lock('for share nowait')->find($year);
            abort_if($academicYear === null, 404);
            $this->rejectConflictIf($academicYear->is_locked, 'The academic year is locked.');

            // Discover the parents without locking the enrollment before its section and student.
            $enrollments = StudentEnrollment::query()->where('academic_year_id', $year);
            $discovered = (clone $enrollments)->find($enrollment);
            abort_if($discovered === null, 404);
            $destinationId = $attributes['to_class_section_id'];
            $this->rejectConflictIf((string) $discovered->class_section_id === $destinationId, 'Choose a different class section.');

            $destination = $this->lockSections($discovered, $destinationId);
            $student = Student::query()->lock('for no key update nowait')->find($discovered->student_id);
            abort_if($student === null, 404);
            $source = $enrollments->lock('for update nowait')->find($enrollment);
            abort_if($source === null, 404);
            $this->rejectConflictIf(
                (string) $source->student_id !== (string) $student->getKey()
                    || (string) $source->class_section_id !== (string) $discovered->class_section_id
                    || (string) $source->grade_level_id !== (string) $destination->grade_level_id,
                'The academic structure changed. Retry the transfer.',
            );
            $this->rejectConflictIf($source->status !== 'active', 'Only active enrollments can be transferred.');
            $this->rejectConflictIf($student->status !== 'active', 'The student is not eligible for transfer.');

            $date = $attributes['transfer_date'];
            if ($date < $academicYear->start_date->format('Y-m-d') || $date > $academicYear->end_date->format('Y-m-d')
                || $date < $source->enrollment_date->format('Y-m-d')) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'The transfer date must be within the academic year and on or after the source enrollment date.',
                ]);
            }
            // A source can have one incoming transfer, but cannot branch or move backward in the audit timeline.
            $conflictingHistory = StudentSectionTransfer::query()->where('from_enrollment_id', $source->getKey())
                ->orWhere(fn (Builder $incoming) => $incoming->where('to_enrollment_id', $source->getKey())->where('transfer_date', '>', $date))
                ->exists();
            $this->rejectConflictIf($conflictingHistory, self::DUPLICATE_MESSAGE);
            $this->ensureDestinationAcceptsStudent($destination, $student);

            // Release the source's slot in the partial unique index before inserting the new active enrollment.
            $source->status = 'transferred';
            $source->end_date = $date;
            abort_unless($source->save(), 500);

            $target = new StudentEnrollment(['enrollment_date' => $date, 'enrollment_type' => 'transfer_internal']);
            $target->student_id = $student->getKey();
            $target->academic_year_id = $academicYear->getKey();
            $target->grade_level_id = $destination->grade_level_id;
            $target->class_section_id = $destination->getKey();
            $target->status = 'active';
            abort_unless($target->save(), 500);

            $audit = new StudentSectionTransfer([
                'student_id' => $student->getKey(),
                'academic_year_id' => $academicYear->getKey(),
                'from_enrollment_id' => $source->getKey(),
                'to_enrollment_id' => $target->getKey(),
                'from_class_section_id' => $source->class_section_id,
                'to_class_section_id' => $destination->getKey(),
                'transfer_date' => $date,
                'transferred_by_user_id' => $actorId,
            ]);
            abort_unless($audit->save(), 500);

            return $audit;
        });

        return response()->json(['data' => [
            'id' => (string) $transfer->getKey(),
            'student_id' => (string) $transfer->student_id,
            'academic_year_id' => (string) $transfer->academic_year_id,
            'from_enrollment_id' => (string) $transfer->from_enrollment_id,
            'to_enrollment_id' => (string) $transfer->to_enrollment_id,
            'from_class_section_id' => (string) $transfer->from_class_section_id,
            'to_class_section_id' => (string) $transfer->to_class_section_id,
            'transfer_date' => $transfer->transfer_date->format('Y-m-d'),
        ]], 201, ['Cache-Control' => 'no-store, private']);
    }

    private function lockTransferTables(): void
    {
        // The capacity query needs a fresh snapshot after taking the section locks.
        if (DB::scalar("select current_setting('transaction_isolation')") !== 'read committed') {
            throw new RuntimeException('Student section transfers require READ COMMITTED isolation.');
        }

        DB::statement('LOCK TABLE public.academic_years, public.educational_stages, public.grade_levels IN ROW SHARE MODE NOWAIT');
        DB::statement('LOCK TABLE public.class_sections IN ROW EXCLUSIVE MODE NOWAIT');
        DB::statement('LOCK TABLE public.students IN ROW SHARE MODE NOWAIT');
        DB::statement('LOCK TABLE public.student_enrollments, public.student_section_transfers IN ROW EXCLUSIVE MODE NOWAIT');
    }

    private function lockSections(StudentEnrollment $source, string $destinationId): ClassSection
    {
        $stageId = GradeLevel::query()->whereKey($source->grade_level_id)->value('educational_stage_id');
        abort_if($stageId === null, 404);
        $stage = EducationalStage::query()->lock('for share nowait')->find($stageId);
        $grade = GradeLevel::query()->lock('for share nowait')->find($source->grade_level_id);

        $sections = ClassSection::query()->whereIn('id', [$source->class_section_id, $destinationId])
            ->orderBy('id')->lock('for update nowait')->get()->keyBy('id');
        $origin = $sections->get($source->class_section_id);
        $destination = $sections->get($destinationId);
        abort_if($stage === null || $grade === null || $origin === null || $destination === null, 404);

        $this->rejectConflictIf(
            (string) $grade->educational_stage_id !== (string) $stage->getKey()
                || (string) $origin->grade_level_id !== (string) $grade->getKey()
                || (string) $origin->academic_year_id !== (string) $source->academic_year_id,
            'The academic structure changed. Retry the transfer.',
        );
        $this->rejectConflictIf(
            $destination->academic_year_id !== $origin->academic_year_id || $destination->grade_level_id !== $origin->grade_level_id,
            'The destination section must belong to the same academic year and grade level.',
        );
        $this->rejectConflictIf(! in_array($stage->code, EducationalStage::CODES, true) || ! $stage->is_active, 'The educational stage is not eligible for transfer.');
        $this->rejectConflictIf(! $grade->is_active, 'The grade level is inactive.');
        $this->rejectConflictIf(! $destination->is_active, 'The destination class section is inactive.');

        return $destination;
    }

    private function ensureDestinationAcceptsStudent(ClassSection $section, Student $student): void
    {
        $eligible = match ($section->gender) {
            'boys' => $student->gender === 'male',
            'girls' => $student->gender === 'female',
            'mixed', null => true,
            default => false,
        };
        $this->rejectConflictIf(! $eligible, 'The student is not eligible for the destination class section.');

        if ($section->capacity !== null) {
            $active = StudentEnrollment::query()->where('class_section_id', $section->getKey())->where('status', 'active')->count();
            $this->rejectConflictIf($active >= $section->capacity, 'The destination class section has reached capacity.');
        }
    }

    private function rejectConflictIf(bool $condition, string $message): void
    {
        if ($condition) {
            abort(response()->json(['message' => $message], 409, ['Cache-Control' => 'no-store, private']));
        }
    }
}
