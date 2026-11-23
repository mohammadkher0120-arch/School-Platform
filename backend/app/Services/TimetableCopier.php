<?php

namespace App\Services;

use App\Exceptions\DomainConflict;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Copies the school periods and weekly lessons of one term to another term of the same academic year.
 * Lessons whose assignment does not cover the target term, or that would clash with another lesson,
 * are reported as skipped instead of failing the whole copy.
 */
class TimetableCopier
{
    /**
     * @param  list<int>|null  $sectionIds  Copy only these sections. Null copies every section.
     * @return array{copied_periods: int, copied_lessons: int, skipped: list<array{lesson_id: int, reason: string}>}
     */
    public function copy(int $yearId, int $sourceTermId, int $targetTermId, ?array $sectionIds, bool $keepRooms): array
    {
        if ($sourceTermId === $targetTermId) {
            throw new DomainConflict('Choose a different term to copy the timetable from.');
        }

        return DB::transaction(function () use ($yearId, $sourceTermId, $targetTermId, $sectionIds, $keepRooms): array {
            $year = AcademicYear::query()->lockForUpdate()->find($yearId);
            abort_if($year === null, 404);
            if ($year->is_locked) {
                throw new DomainConflict('The academic year is locked.');
            }
            $terms = AcademicTerm::query()->where('academic_year_id', $yearId)->whereIn('id', [$sourceTermId, $targetTermId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $terms->get($sourceTermId);
            $target = $terms->get($targetTermId);
            abort_if($source === null || $target === null, 404);
            if ($target->is_locked) {
                throw new DomainConflict('The target academic term is locked.');
            }

            $existing = DB::table('public.weekly_timetable_entries')->where('academic_term_id', $targetTermId)
                ->when($sectionIds !== null, fn ($query) => $query->whereIn('class_section_id', $sectionIds))->exists();
            if ($existing) {
                throw new DomainConflict('The target term already has lessons for the selected sections.');
            }

            [$periods, $createdPeriods] = $this->copyPeriods($year, $source, $target);
            $lessons = DB::table('public.weekly_timetable_entries')->where('academic_term_id', $sourceTermId)
                ->when($sectionIds !== null, fn ($query) => $query->whereIn('class_section_id', $sectionIds))
                ->orderBy('id')->get();

            $copied = 0;
            $skipped = [];
            foreach ($lessons as $lesson) {
                $assignment = $this->coveringAssignment($lesson, $target);
                if ($assignment === null) {
                    $skipped[] = ['lesson_id' => (int) $lesson->id, 'reason' => 'no_covering_assignment'];

                    continue;
                }
                try {
                    DB::transaction(fn () => DB::table('public.weekly_timetable_entries')->insert([
                        'academic_year_id' => $yearId, 'academic_term_id' => $targetTermId, 'class_section_id' => $lesson->class_section_id,
                        'teacher_class_assignment_id' => $assignment, 'teacher_id' => $lesson->teacher_id, 'subject_id' => $lesson->subject_id,
                        'school_period_id' => $periods[(int) $lesson->school_period_id], 'weekday' => $lesson->weekday,
                        'start_time' => $lesson->start_time, 'end_time' => $lesson->end_time,
                        'term_start_date' => $target->start_date->toDateString(), 'term_end_date' => $target->end_date->toDateString(),
                        'room_id' => $keepRooms ? $lesson->room_id : null,
                    ]));
                    $copied++;
                } catch (QueryException $exception) {
                    // 23P01 is an exclusion violation: another lesson already occupies the section, teacher or room slot.
                    if (($exception->errorInfo[0] ?? '') !== '23P01') {
                        throw $exception;
                    }
                    $skipped[] = ['lesson_id' => (int) $lesson->id, 'reason' => 'slot_conflict'];
                }
            }

            return ['copied_periods' => $createdPeriods, 'copied_lessons' => $copied, 'skipped' => $skipped];
        });
    }

    /**
     * Makes every period of the source term exist in the target term and maps the source ids to the target ids.
     *
     * @return array{0: array<int, int>, 1: int} The id map and the number of periods created
     */
    private function copyPeriods(AcademicYear $year, AcademicTerm $source, AcademicTerm $target): array
    {
        $existing = DB::table('public.school_periods')->where('academic_term_id', $target->getKey())->get()->keyBy('period_number');
        $map = [];
        $created = 0;
        foreach (DB::table('public.school_periods')->where('academic_term_id', $source->getKey())->orderBy('period_number')->get() as $period) {
            $match = $existing->get($period->period_number);
            if ($match !== null) {
                if ($match->start_time !== $period->start_time || $match->end_time !== $period->end_time) {
                    throw new DomainConflict("Period {$period->period_number} has different times in the target term.");
                }
                $map[(int) $period->id] = (int) $match->id;

                continue;
            }
            $map[(int) $period->id] = (int) DB::table('public.school_periods')->insertGetId([
                'academic_year_id' => $year->getKey(), 'academic_term_id' => $target->getKey(), 'period_number' => $period->period_number,
                'start_time' => $period->start_time, 'end_time' => $period->end_time,
            ]);
            $created++;
        }

        return [$map, $created];
    }

    /**
     * An active assignment with the same section, subject and teacher that covers every occurrence of the lesson
     * in the target term, or null when the weekday does not occur or no assignment covers it.
     */
    private function coveringAssignment(object $lesson, AcademicTerm $target): ?int
    {
        $first = $target->start_date->addDays(($lesson->weekday - $target->start_date->isoWeekday() + 7) % 7);
        $last = $target->end_date->subDays(($target->end_date->isoWeekday() - $lesson->weekday + 7) % 7);
        if ($first->gt($last)) {
            return null;
        }

        $id = DB::table('public.teacher_class_assignments')->where('class_section_id', $lesson->class_section_id)
            ->where('subject_id', $lesson->subject_id)->where('teacher_id', $lesson->teacher_id)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('academic_term_id')->orWhere('academic_term_id', $target->getKey()))
            ->where('start_date', '<=', $first->toDateString())
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $last->toDateString()))
            ->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }
}
