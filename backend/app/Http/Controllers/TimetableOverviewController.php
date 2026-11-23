<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Models\AcademicTerm;
use App\Models\ClassSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Cross-section views of the weekly timetable: the whole school and one teacher.
 */
class TimetableOverviewController extends Controller
{
    use RespondsWithJson;

    public function school(Request $request, string $year, string $term): JsonResponse
    {
        $filters = $this->listQuery($request, [
            'weekday' => ['1', '2', '3', '4', '5', '6', '7'], 'class_section_id' => 'id', 'teacher_id' => 'id', 'subject_id' => 'id', 'room_id' => 'id',
        ]);
        $query = $this->lessons($this->term($year, $term));
        foreach (['weekday', 'class_section_id', 'teacher_id', 'subject_id', 'room_id'] as $column) {
            if ($filters[$column] !== null) {
                $query->where('lesson.'.$column, (int) $filters[$column]);
            }
        }
        if ($filters['after_id'] !== null) {
            $query->where('lesson.id', '>', $filters['after_id']);
        }

        return $this->page($query->orderBy('lesson.id')->limit(self::PAGE_SIZE + 1)->get(), $this->present(...));
    }

    public function teacher(Request $request, string $year, string $term, string $teacher): JsonResponse
    {
        $teacherId = $this->identifier($teacher);
        abort_unless(Gate::allows('viewTeacherTimetable', [ClassSection::class, $teacherId]), 403);
        $filters = $this->listQuery($request);
        abort_unless(DB::table('public.teachers')->where('id', $teacherId)->exists(), 404);
        $query = $this->lessons($this->term($year, $term))->where('lesson.teacher_id', $teacherId);
        if ($filters['after_id'] !== null) {
            $query->where('lesson.id', '>', $filters['after_id']);
        }

        return $this->page($query->orderBy('lesson.id')->limit(self::PAGE_SIZE + 1)->get(), $this->present(...));
    }

    private function term(string $year, string $term): AcademicTerm
    {
        $record = AcademicTerm::query()->where('academic_year_id', $this->identifier($year))->find($this->identifier($term));
        abort_if($record === null, 404);

        return $record;
    }

    private function lessons(AcademicTerm $term)
    {
        return DB::table('public.weekly_timetable_entries as lesson')->join('public.school_periods as period', 'period.id', '=', 'lesson.school_period_id')
            ->where('lesson.academic_term_id', $term->getKey())
            ->select('lesson.id', 'lesson.class_section_id', 'lesson.teacher_id', 'lesson.subject_id', 'lesson.room_id', 'lesson.weekday',
                'lesson.start_time', 'lesson.end_time', 'lesson.school_period_id', 'period.period_number');
    }

    private function present(object $lesson): array
    {
        return [
            'id' => (string) $lesson->id,
            'class_section_id' => (string) $lesson->class_section_id,
            'teacher_id' => (string) $lesson->teacher_id,
            'subject_id' => (string) $lesson->subject_id,
            'room_id' => $lesson->room_id === null ? null : (string) $lesson->room_id,
            'weekday' => (int) $lesson->weekday,
            'school_period_id' => (string) $lesson->school_period_id,
            'period_number' => (int) $lesson->period_number,
            'start_time' => substr($lesson->start_time, 0, 5),
            'end_time' => substr($lesson->end_time, 0, 5),
        ];
    }
}
