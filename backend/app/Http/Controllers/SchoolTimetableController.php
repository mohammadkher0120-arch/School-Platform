<?php

namespace App\Http\Controllers;

use App\Http\Requests\SchoolPeriodRequest;
use App\Http\Requests\WeeklyTimetableEntryRequest;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\EducationalStage;
use App\Models\GradeLevel;
use App\Models\Room;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherClassAssignment;
use App\Support\Keyset;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SchoolTimetableController extends Controller
{
    public function periods(Request $request, string $year, string $term): JsonResponse
    {
        $context = $this->findTerm($year, $term);
        $query = $this->termRows('school_periods', $context);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.school_periods', ['period_number' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->periodData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function storePeriod(SchoolPeriodRequest $request, string $year, string $term): JsonResponse
    {
        return $this->savePeriod($request, $year, $term);
    }

    public function updatePeriod(SchoolPeriodRequest $request, string $year, string $term, string $period): JsonResponse
    {
        return $this->savePeriod($request, $year, $term, $this->id($period));
    }

    private function savePeriod(SchoolPeriodRequest $request, string $year, string $term, ?int $id = null): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($year, $term, $id, $attributes): object {
            $context = $this->findTerm($year, $term, write: true);
            DB::statement('LOCK TABLE public.school_periods IN ROW EXCLUSIVE MODE NOWAIT');
            DB::statement('LOCK TABLE public.weekly_timetable_entries IN ACCESS SHARE MODE NOWAIT');
            $periods = $this->termRows('school_periods', $context);
            $values = $attributes;
            if ($id !== null) {
                $existing = $this->findRow((clone $periods)->lock('for update nowait'), $id);
                $previous = $this->periodData($existing);
                $values = array_replace($previous, $attributes);
                if ($values === $previous) {
                    return $existing;
                }
                $this->conflictIf(
                    DB::table('public.weekly_timetable_entries')->where('school_period_id', $id)->exists(),
                    'A scheduled school period cannot be changed.',
                );
            }
            if ($values['start_time'] >= $values['end_time']) {
                throw ValidationException::withMessages(['end_time' => 'The end time must be later than the start time.']);
            }
            if ($id === null) {
                $id = $periods->insertGetId([
                    'academic_year_id' => $context->academic_year_id,
                    'academic_term_id' => $context->getKey(),
                    ...$attributes,
                ]);
            } else {
                (clone $periods)->where('id', $id)->update([...$attributes, 'updated_at' => now()]);
            }

            return $this->findRow($periods, $id);
        });

        return $this->respond($this->periodData($record), $id === null ? 201 : 200);
    }

    public function timetable(Request $request, string $year, string $term, string $section): JsonResponse
    {
        $context = $this->findTerm($year, $term);
        $parent = $this->findSection($context, $this->id($section));
        $query = $this->sectionEntries($context, $parent);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.weekly_timetable_entries', ['weekday' => 'asc', 'start_time' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->lessonData(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function storeLesson(WeeklyTimetableEntryRequest $request, string $year, string $term, string $section): JsonResponse
    {
        return $this->saveLesson($request, $year, $term, $section);
    }

    public function updateLesson(WeeklyTimetableEntryRequest $request, string $year, string $term, string $section, string $entry): JsonResponse
    {
        return $this->saveLesson($request, $year, $term, $section, $this->id($entry));
    }

    private function saveLesson(WeeklyTimetableEntryRequest $request, string $year, string $term, string $section, ?int $id = null): JsonResponse
    {
        $sectionId = $this->id($section);
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($year, $term, $sectionId, $id, $attributes): object {
            $context = $this->findTerm($year, $term, write: true);
            DB::statement('LOCK TABLE public.educational_stages, public.grade_levels, public.class_sections, public.subjects, public.teachers, public.teacher_class_assignments, public.school_periods IN ROW SHARE MODE NOWAIT');
            DB::statement('LOCK TABLE public.weekly_timetable_entries IN ROW EXCLUSIVE MODE NOWAIT');
            $parent = $this->lockEligibleSection($context, $sectionId);
            $entries = $this->sectionEntries($context, $parent);

            $values = $attributes;
            if ($id !== null) {
                $existing = $this->findRow((clone $entries)->lock('for no key update nowait'), $id);
                $previous = [
                    'weekday' => (int) $existing->weekday,
                    'school_period_id' => (int) $existing->school_period_id,
                    'teacher_class_assignment_id' => (int) $existing->teacher_class_assignment_id,
                    'room_id' => $existing->room_id === null ? null : (int) $existing->room_id,
                ];
                $values = array_replace($previous, $attributes);
                if ($values === $previous) {
                    return $existing;
                }
            }

            $assignment = $this->lockEligibleAssignment($context, $parent, $values['teacher_class_assignment_id']);
            // A new lesson uses the home room of its section unless the request chooses another room or none.
            if ($id === null && ! array_key_exists('room_id', $values)) {
                $values['room_id'] = $parent->room_id;
            }
            $this->requireUsableRoom($values['room_id'] ?? null, $id === null || (int) ($existing->room_id ?? 0) !== (int) ($values['room_id'] ?? 0));
            $this->requireWeeklyQuota($context, $parent, $assignment, $id, $id === null || (int) $existing->teacher_class_assignment_id !== (int) $assignment->getKey());
            $period = $this->findRow($this->termRows('school_periods', $context)->lock('for share nowait'), $values['school_period_id']);
            $this->validateRecurrence($context, $assignment, $values['weekday']);
            $values += [
                'teacher_id' => $assignment->teacher_id,
                'subject_id' => $assignment->subject_id,
                'start_time' => $period->start_time,
                'end_time' => $period->end_time,
            ];

            if ($id === null) {
                $id = $entries->insertGetId([
                    ...$values,
                    'academic_year_id' => $context->academic_year_id,
                    'academic_term_id' => $context->getKey(),
                    'class_section_id' => $parent->getKey(),
                    'term_start_date' => $context->start_date->toDateString(),
                    'term_end_date' => $context->end_date->toDateString(),
                ]);
            } else {
                (clone $entries)->where('id', $id)->update([...$values, 'updated_at' => now()]);
            }

            return $this->findRow($entries, $id);
        });

        return $this->respond($this->lessonData($record), $id === null ? 201 : 200);
    }

    private function findTerm(string $year, string $term, bool $write = false): AcademicTerm
    {
        $yearId = $this->id($year);
        $termId = $this->id($term);
        $query = AcademicTerm::query()->where('academic_year_id', $yearId);
        if ($write) {
            DB::statement('LOCK TABLE public.academic_years, public.academic_terms IN ROW SHARE MODE NOWAIT');
            $parent = AcademicYear::query()->lock('for share nowait')->find($yearId);
            abort_if($parent === null, 404);
            $this->conflictIf($parent->is_locked, 'The academic year is locked.');
            $query->lock('for share nowait');
        }
        $context = $query->find($termId);
        abort_if($context === null, 404);
        if ($write) {
            $this->conflictIf($context->is_locked, 'The academic term is locked.');
            $this->conflictIf(
                $context->start_date->lt($parent->start_date) || $context->end_date->gt($parent->end_date),
                'The academic term dates must be within the academic year.',
            );
        }

        return $context;
    }

    private function lockEligibleSection(AcademicTerm $term, int $id): ClassSection
    {
        $gradeId = $this->findSection($term, $id)->grade_level_id;
        $stageId = GradeLevel::query()->whereKey($gradeId)->value('educational_stage_id');
        $stage = EducationalStage::query()->lock('for share nowait')->find($stageId);
        $grade = GradeLevel::query()->lock('for share nowait')->find($gradeId);
        $section = $this->findSection($term, $id, lock: true);
        $this->conflictIf(
            $stage === null || $grade === null || $grade->educational_stage_id !== (int) $stageId || $section->grade_level_id !== $gradeId
                || ! $stage->is_active || ! in_array($stage->code, EducationalStage::CODES, true) || ! $grade->is_active || ! $section->is_active,
            'The class section is not eligible for timetable changes.',
        );

        return $section;
    }

    private function lockEligibleAssignment(AcademicTerm $term, ClassSection $section, int $id): TeacherClassAssignment
    {
        // The section lock also serializes the assignment API's writes.
        $assignment = TeacherClassAssignment::query()->where('academic_year_id', $term->academic_year_id)
            ->where('class_section_id', $section->getKey())->where('grade_level_id', $section->grade_level_id)->find($id);
        abort_if($assignment === null, 404);
        $subject = Subject::query()->lock('for share nowait')->find($assignment->subject_id);
        $teacher = Teacher::query()->lock('for share nowait')->find($assignment->teacher_id);
        $assignment = TeacherClassAssignment::query()->lock('for share nowait')->find($id);
        abort_if($assignment === null, 404);
        $this->conflictIf(
            ! $assignment->is_active || (int) $assignment->subject_id !== (int) $subject?->getKey()
                || (int) $assignment->teacher_id !== (int) $teacher?->getKey()
                || ($assignment->academic_term_id !== null && (int) $assignment->academic_term_id !== (int) $term->getKey())
                || ! $subject?->is_active || ! $teacher?->is_active,
            'The teacher assignment is not eligible for this timetable.',
        );

        return $assignment;
    }

    private function requireUsableRoom(?int $roomId, bool $changed): void
    {
        $this->conflictIf(
            $roomId !== null && $changed && ! Room::query()->whereKey($roomId)->where('is_active', true)->exists(),
            'The room is inactive or does not exist.',
        );
    }

    /**
     * A subject cannot be scheduled for more weekly periods than its curriculum entry allows.
     */
    private function requireWeeklyQuota(AcademicTerm $term, ClassSection $section, TeacherClassAssignment $assignment, ?int $lessonId, bool $applies): void
    {
        if (! $applies) {
            return;
        }
        $limit = DB::table('public.curriculum_subjects')->where('academic_year_id', $term->academic_year_id)
            ->where('grade_level_id', $section->grade_level_id)->where('subject_id', $assignment->subject_id)->value('weekly_periods');
        if ($limit === null) {
            return;
        }
        $scheduled = $this->sectionEntries($term, $section)->where('subject_id', $assignment->subject_id)
            ->when($lessonId !== null, fn (Builder $query) => $query->where('id', '<>', $lessonId))->count();
        $this->conflictIf($scheduled >= (int) $limit, 'The subject already has all of its weekly periods scheduled.');
    }

    private function validateRecurrence(AcademicTerm $term, TeacherClassAssignment $assignment, int $weekday): void
    {
        $first = $term->start_date->addDays(($weekday - $term->start_date->isoWeekday() + 7) % 7);
        $last = $term->end_date->subDays(($term->end_date->isoWeekday() - $weekday + 7) % 7);
        if ($first->gt($last)) {
            throw ValidationException::withMessages(['weekday' => 'This weekday does not occur in the academic term.']);
        }
        $this->conflictIf(
            $first->lt($assignment->start_date) || ($assignment->end_date !== null && $last->gt($assignment->end_date)),
            'The teacher assignment must cover every occurrence of this weekly lesson.',
        );
    }

    private function findSection(AcademicTerm $term, int $id, bool $lock = false): ClassSection
    {
        $query = ClassSection::query()->where('academic_year_id', $term->academic_year_id);
        if ($lock) {
            $query->lock('for update nowait');
        }
        $section = $query->find($id);
        abort_if($section === null, 404);

        return $section;
    }

    private function termRows(string $table, AcademicTerm $term): Builder
    {
        return DB::table('public.'.$table)->where('academic_year_id', $term->academic_year_id)->where('academic_term_id', $term->getKey());
    }

    private function sectionEntries(AcademicTerm $term, ClassSection $section): Builder
    {
        return $this->termRows('weekly_timetable_entries', $term)->where('class_section_id', $section->getKey());
    }

    private function findRow(Builder $query, int $id): object
    {
        $record = $query->find($id);
        abort_if($record === null, 404);

        return $record;
    }

    private function id(string $id): int
    {
        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($value === false, 404);

        return $value;
    }

    private function periodData(object $period): array
    {
        return [
            'id' => (int) $period->id,
            'academic_year_id' => (int) $period->academic_year_id,
            'academic_term_id' => (int) $period->academic_term_id,
            'period_number' => (int) $period->period_number,
            'start_time' => substr($period->start_time, 0, 5),
            'end_time' => substr($period->end_time, 0, 5),
        ];
    }

    private function lessonData(object $lesson): array
    {
        return [
            'id' => (int) $lesson->id,
            'academic_year_id' => (int) $lesson->academic_year_id,
            'academic_term_id' => (int) $lesson->academic_term_id,
            'class_section_id' => (int) $lesson->class_section_id,
            'weekday' => (int) $lesson->weekday,
            'school_period_id' => (int) $lesson->school_period_id,
            'teacher_class_assignment_id' => (int) $lesson->teacher_class_assignment_id,
            'teacher_id' => (int) $lesson->teacher_id,
            'subject_id' => (int) $lesson->subject_id,
            'start_time' => substr($lesson->start_time, 0, 5),
            'end_time' => substr($lesson->end_time, 0, 5),
            'room_id' => $lesson->room_id === null ? null : (int) $lesson->room_id,
        ];
    }

    private function respond(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }

    private function conflictIf(bool $condition, string $message): void
    {
        if ($condition) {
            abort(response()->json(['message' => $message], 409, ['Cache-Control' => 'no-store, private']));
        }
    }
}
