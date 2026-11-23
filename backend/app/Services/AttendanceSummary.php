<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Attendance counts per student or per month from either source: per-lesson records or daily (homeroom) records.
 * The attendance rate is (present + late) / total as a percentage with two decimals.
 */
class AttendanceSummary
{
    public const SOURCES = ['daily', 'lesson'];

    public const GROUPS = ['student', 'month'];

    /**
     * Rows of (student_id, class_section_id, attendance_date, status) between the dates, for the chosen source.
     */
    public function rows(string $source, string $from, string $to): Builder
    {
        $query = $source === 'lesson'
            ? DB::table('public.student_attendance_records as record')->join('public.attendance_sessions as session', 'session.id', '=', 'record.attendance_session_id')
                ->select('record.student_id', 'record.class_section_id', 'session.attendance_date', 'record.status')
            : DB::table('public.daily_attendance_records as record')->select('record.student_id', 'record.class_section_id', 'record.attendance_date', 'record.status');
        $column = $source === 'lesson' ? 'session.attendance_date' : 'record.attendance_date';

        return $query->whereBetween($column, [$from, $to]);
    }

    /**
     * Wrap the rows and aggregate them with the given grouping expression.
     */
    public function aggregate(Builder $rows, string $groupExpression, string $alias): Builder
    {
        return DB::query()->fromSub($rows, 'a')->selectRaw(
            "{$groupExpression} as {$alias}, "
            ."count(*) filter (where status = 'present') as present, count(*) filter (where status = 'absent') as absent, "
            ."count(*) filter (where status = 'late') as late, count(*) filter (where status = 'excused') as excused, count(*) as total"
        )->groupByRaw($groupExpression);
    }

    /**
     * @return array{present: int, absent: int, late: int, excused: int, total: int, attendance_rate: string|null}
     */
    public function counts(object $row): array
    {
        $present = (int) $row->present;
        $late = (int) $row->late;
        $total = (int) $row->total;

        return [
            'present' => $present, 'absent' => (int) $row->absent, 'late' => $late, 'excused' => (int) $row->excused, 'total' => $total,
            'attendance_rate' => $total === 0 ? null
                : (string) BigDecimal::of($present + $late)->multipliedBy(100)->dividedBy($total, 2, RoundingMode::HalfUp),
        ];
    }
}
