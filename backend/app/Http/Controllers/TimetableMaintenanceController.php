<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\CopyTimetableRequest;
use App\Services\TimetableCopier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Removes lessons and periods that were never used, and copies a term timetable to another term.
 */
class TimetableMaintenanceController extends Controller
{
    use RespondsWithJson;

    public function destroyLesson(string $year, string $term, string $section, string $entry): JsonResponse
    {
        $lessonId = $this->identifier($entry);
        DB::transaction(function () use ($year, $term, $section, $lessonId): void {
            $this->requireWritableTerm($year, $term);
            $lesson = DB::table('public.weekly_timetable_entries')->where('academic_year_id', $this->identifier($year))
                ->where('academic_term_id', $this->identifier($term))->where('class_section_id', $this->identifier($section))
                ->lockForUpdate()->find($lessonId);
            abort_if($lesson === null, 404);
            if (DB::table('public.attendance_sessions')->where('weekly_timetable_entry_id', $lessonId)->exists()) {
                $this->conflict('The lesson has recorded attendance and cannot be deleted.');
            }
            DB::table('public.weekly_timetable_entries')->where('id', $lessonId)->delete();
        });

        return $this->message('The lesson was deleted.', 200);
    }

    public function destroyPeriod(string $year, string $term, string $period): JsonResponse
    {
        $periodId = $this->identifier($period);
        DB::transaction(function () use ($year, $term, $periodId): void {
            $this->requireWritableTerm($year, $term);
            $row = DB::table('public.school_periods')->where('academic_year_id', $this->identifier($year))
                ->where('academic_term_id', $this->identifier($term))->lockForUpdate()->find($periodId);
            abort_if($row === null, 404);
            if (DB::table('public.weekly_timetable_entries')->where('school_period_id', $periodId)->exists()) {
                $this->conflict('A scheduled school period cannot be deleted.');
            }
            DB::table('public.school_periods')->where('id', $periodId)->delete();
        });

        return $this->message('The school period was deleted.', 200);
    }

    public function copy(CopyTimetableRequest $request, TimetableCopier $copier, string $year, string $term): JsonResponse
    {
        $sections = $request->validated('class_section_ids');

        return $this->respond($copier->copy(
            $this->identifier($year), (int) $request->validated('source_term_id'), $this->identifier($term),
            $sections === null ? null : array_map('intval', $sections), $request->validated('keep_rooms') ?? true,
        ), 201);
    }

    private function requireWritableTerm(string $year, string $term): void
    {
        $yearRow = DB::table('public.academic_years')->where('id', $this->identifier($year))->lockForUpdate()->first();
        abort_if($yearRow === null, 404);
        if ($yearRow->is_locked) {
            $this->conflict('The academic year is locked.');
        }
        $termRow = DB::table('public.academic_terms')->where('academic_year_id', $yearRow->id)->where('id', $this->identifier($term))->lockForUpdate()->first();
        abort_if($termRow === null, 404);
        if ($termRow->is_locked) {
            $this->conflict('The academic term is locked.');
        }
    }
}
