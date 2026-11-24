<?php

namespace Database\Factories;

use App\Models\AttendanceSession;
use App\Models\User;
use App\Models\WeeklyTimetableEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceSession>
 */
class AttendanceSessionFactory extends Factory
{
    protected $model = AttendanceSession::class;

    public function definition(): array
    {
        return [
            'weekly_timetable_entry_id' => WeeklyTimetableEntry::factory(),
            'academic_year_id' => fn (array $a): int => WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('academic_year_id'),
            'academic_term_id' => fn (array $a): int => WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('academic_term_id'),
            'class_section_id' => fn (array $a): int => WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('class_section_id'),
            'school_period_id' => fn (array $a): int => WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('school_period_id'),
            'teacher_class_assignment_id' => fn (array $a): int => WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('teacher_class_assignment_id'),
            'teacher_id' => fn (array $a): int => WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('teacher_id'),
            'subject_id' => fn (array $a): int => WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('subject_id'),
            // The first date of the term that falls on the lesson's weekday.
            'attendance_date' => function (array $a): string {
                $entry = WeeklyTimetableEntry::query()->findOrFail($a['weekly_timetable_entry_id']);
                $date = CarbonImmutable::parse((string) $entry->term_start_date->toDateString());
                while ($date->isoWeekday() !== (int) $entry->weekday) {
                    $date = $date->addDay();
                }

                return $date->toDateString();
            },
            'start_time' => fn (array $a): string => (string) WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('start_time'),
            'end_time' => fn (array $a): string => (string) WeeklyTimetableEntry::query()->whereKey($a['weekly_timetable_entry_id'])->value('end_time'),
            'recorded_by_user_id' => User::factory(),
        ];
    }
}
