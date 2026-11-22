<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class HistoricalSectionEnrollment
{
    public function eligible(int $year, int $section, string $date, array $studentIds, string $uncertainHistoryMessage): array
    {
        // Transfers acquire student locks before enrollment locks. Keep the same order.
        DB::table('public.students')->whereIn('id', $studentIds)->orderBy('id')->lock('for no key update nowait')->get(['id']);
        $history = DB::table('public.student_enrollments')->where('academic_year_id', $year)
            ->whereIn('student_id', $studentIds)->orderBy('id')->lock('for no key update nowait')->get();
        $ids = $history->pluck('id');
        $transfers = DB::table('public.student_section_transfers')->whereIn('from_enrollment_id', $ids)
            ->orWhereIn('to_enrollment_id', $ids)->get(['from_enrollment_id', 'to_enrollment_id', 'transfer_date']);
        $incoming = $transfers->keyBy('to_enrollment_id');
        $outgoing = $transfers->keyBy('from_enrollment_id');
        $byStudent = $history->groupBy('student_id');
        $resolved = [];

        foreach ($studentIds as $studentId) {
            $matches = [];
            foreach ($byStudent->get($studentId, []) as $row) {
                $arrival = $incoming->get($row->id)?->transfer_date;
                $departure = $outgoing->get($row->id)?->transfer_date;
                $start = $arrival ?? $row->enrollment_date;
                $end = $departure ?? $row->end_date;
                if ($date < $start || ($end !== null && $date > $end)) {
                    continue;
                }
                $this->conflictIf(
                    ($arrival === null && $row->enrollment_type === 'transfer_internal')
                        || ($departure === null && $row->status === 'transferred')
                        || ($end === null && $row->status !== 'active')
                        || ($departure === null && $date === $end),
                    $uncertainHistoryMessage,
                );
                if ($date !== $departure) {
                    $matches[] = $row;
                }
            }
            $this->conflictIf(count($matches) !== 1 || (int) $matches[0]->class_section_id !== $section,
                'The student did not have an unambiguous enrollment in this section on this date.');
            $resolved[$studentId] = $matches[0]->id;
        }

        return $resolved;
    }

    private function conflictIf(bool $condition, string $message): void
    {
        if ($condition) {
            abort(response()->json(['message' => $message], 409, ['Cache-Control' => 'no-store, private']));
        }
    }
}
