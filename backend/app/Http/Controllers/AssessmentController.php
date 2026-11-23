<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssessmentRequest;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\ClassSection;
use App\Models\CurriculumSubject;
use App\Services\SchoolCalendar;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssessmentController extends Controller
{
    public function index(Request $request, string $year, string $term, string $section): JsonResponse
    {
        [$academicTerm, $classSection] = $this->context($year, $term, $section);
        $query = $this->assessments($academicTerm, $classSection);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.assessments', ['scheduled_date' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->data(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function store(AssessmentRequest $request, string $year, string $term, string $section): JsonResponse
    {
        $subject = $request->validated('subject_id');
        $attributes = $request->safe()->except('subject_id');

        $record = DB::transaction(function () use ($year, $term, $section, $subject, $attributes): Assessment {
            [$academicTerm, $classSection] = $this->context($year, $term, $section, write: true);
            $curriculum = CurriculumSubject::query()->where([
                'academic_year_id' => $academicTerm->academic_year_id,
                'grade_level_id' => $classSection->grade_level_id,
                'subject_id' => $subject,
            ])->lock('for share nowait')->first();
            if ($curriculum === null || $curriculum->is_elective) {
                throw ValidationException::withMessages(['subject_id' => 'Select a mandatory subject from the curriculum for this year and grade.']);
            }

            $this->validateDate($academicTerm, $attributes['scheduled_date'], checkHolidays: true);
            $record = new Assessment($attributes);
            $record->academic_year_id = $academicTerm->academic_year_id;
            $record->academic_term_id = $academicTerm->id;
            $record->class_section_id = $classSection->id;
            $record->grade_level_id = $classSection->grade_level_id;
            $record->subject_id = $subject;
            $record->term_start_date = $academicTerm->start_date->toDateString();
            $record->term_end_date = $academicTerm->end_date->toDateString();
            abort_unless($record->save(), 500);

            return $record;
        });

        return $this->response($this->data($record), 201);
    }

    public function update(AssessmentRequest $request, string $year, string $term, string $section, string $assessment): JsonResponse
    {
        $id = $this->id($assessment);
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($year, $term, $section, $id, $attributes): Assessment {
            [$academicTerm, $classSection] = $this->context($year, $term, $section, write: true);
            $record = $this->assessments($academicTerm, $classSection)->lock('for no key update nowait')->find($id);
            abort_if($record === null, 404);

            $record->fill($attributes);
            $this->validateDate($academicTerm, $record->scheduled_date->toDateString(), checkHolidays: $record->isDirty('scheduled_date'));
            if ($record->isDirty()) {
                abort_unless($record->save(), 500);
            }

            return $record;
        });

        return $this->response($this->data($record));
    }

    private function context(string $year, string $term, string $section, bool $write = false): array
    {
        $yearId = $this->id($year);
        $yearQuery = AcademicYear::query();
        $termQuery = AcademicTerm::query()->where('academic_year_id', $yearId);
        $sectionQuery = ClassSection::query()->where('academic_year_id', $yearId);
        if ($write) {
            $yearQuery->lock('for share nowait');
            $termQuery->lock('for share nowait');
            $sectionQuery->lock('for share nowait');
        }
        $academicYear = $yearQuery->find($yearId);
        $academicTerm = $termQuery->find($this->id($term));
        $classSection = $sectionQuery->find($this->id($section));
        abort_if($academicYear === null || $academicTerm === null || $classSection === null, 404);
        abort_if($write && ($academicYear->is_locked || $academicTerm->is_locked),
            response()->json(['message' => 'The academic year or term is locked.'], 409));

        return [$academicTerm, $classSection];
    }

    private function assessments(AcademicTerm $term, ClassSection $section): Builder
    {
        return Assessment::query()->where([
            'academic_year_id' => $term->academic_year_id,
            'academic_term_id' => $term->id,
            'class_section_id' => $section->id,
        ]);
    }

    private function validateDate(AcademicTerm $term, string $date, bool $checkHolidays = false): void
    {
        if ($date < $term->start_date->toDateString() || $date > $term->end_date->toDateString()) {
            throw ValidationException::withMessages(['scheduled_date' => 'The scheduled date must be within the academic term.']);
        }
        if ($checkHolidays && app(SchoolCalendar::class)->isNonInstructional($term->academic_year_id, $date)) {
            throw ValidationException::withMessages(['scheduled_date' => 'The scheduled date falls on a school holiday.']);
        }
    }

    private function id(string $id): int
    {
        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($value === false, 404);

        return $value;
    }

    private function data(Assessment $record): array
    {
        return [
            'id' => $record->id,
            'academic_year_id' => $record->academic_year_id,
            'academic_term_id' => $record->academic_term_id,
            'class_section_id' => $record->class_section_id,
            'subject_id' => $record->subject_id,
            'title' => $record->title,
            'scheduled_date' => $record->scheduled_date->toDateString(),
            'maximum_score' => $record->maximum_score,
            'category' => $record->category,
        ];
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }
}
