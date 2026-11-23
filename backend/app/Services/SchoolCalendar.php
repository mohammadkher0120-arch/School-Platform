<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Answers calendar questions that depend on the holidays and non-instructional days of an academic year.
 */
class SchoolCalendar
{
    public function isNonInstructional(int $academicYearId, string $date): bool
    {
        return DB::table('public.school_holidays')->where('academic_year_id', $academicYearId)
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)->exists();
    }
}
