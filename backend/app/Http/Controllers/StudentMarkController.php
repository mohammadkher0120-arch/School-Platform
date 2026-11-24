<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudentMarkRequest;
use App\Services\Grading\PublicationGuard;
use App\Services\HistoricalSectionEnrollment;
use App\Support\Keyset;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StudentMarkController extends Controller
{
    public function index(Request $request, string $year, string $term, string $section, string $assessment): JsonResponse
    {
        $parent = $this->assessment($year, $term, $section, $assessment);
        $query = $this->marks($parent);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.student_marks', ['student_id' => 'asc']);
        $records = $query->get();

        return response()->json(Keyset::page($records, $this->data(...)), 200, ['Cache-Control' => 'no-store, private']);
    }

    public function store(StudentMarkRequest $request, HistoricalSectionEnrollment $history, string $year, string $term, string $section, string $assessment): JsonResponse
    {
        $records = $request->validated('records');
        $actor = $request->user('web')->getAuthIdentifier();
        $data = DB::transaction(function () use ($year, $term, $section, $assessment, $records, $actor, $history): array {
            $parent = $this->assessment($year, $term, $section, $assessment, write: true);
            app(PublicationGuard::class)->assertTermOpen((int) $parent->academic_year_id, (int) $parent->academic_term_id, (int) $parent->class_section_id);
            $studentIds = array_column($records, 'student_id');
            $enrollments = $history->eligible(
                (int) $parent->academic_year_id, (int) $parent->class_section_id, $parent->scheduled_date, $studentIds,
                'Enrollment history does not establish mark eligibility on the assessment date.',
            );
            $scope = [
                'assessment_id' => $parent->id,
                'academic_year_id' => $parent->academic_year_id,
                'academic_term_id' => $parent->academic_term_id,
                'class_section_id' => $parent->class_section_id,
                'grade_level_id' => $parent->grade_level_id,
                'subject_id' => $parent->subject_id,
                'scheduled_date' => $parent->scheduled_date,
                'maximum_score' => $parent->maximum_score,
                'recorded_by_user_id' => $actor,
            ];
            $rows = [];
            foreach ($records as $index => $record) {
                $student = $record['student_id'];
                $rows[] = $scope + [
                    'student_id' => $student,
                    'student_enrollment_id' => $enrollments[$student],
                    'status' => $record['status'],
                    'score' => $this->score($record['score'], $parent->maximum_score, "records.$index.score"),
                ];
            }
            DB::table('public.student_marks')->insert($rows);

            return $this->marks($parent)->whereIn('student_id', $studentIds)->orderBy('student_id')->get()->map($this->data(...))->all();
        });

        return $this->response($data, 201);
    }

    public function update(StudentMarkRequest $request, string $year, string $term, string $section, string $assessment, string $mark): JsonResponse
    {
        $attributes = $request->validated();
        $actor = $request->user('web')->getAuthIdentifier();
        $record = DB::transaction(function () use ($year, $term, $section, $assessment, $mark, $attributes, $actor): object {
            $parent = $this->assessment($year, $term, $section, $assessment, write: true);
            app(PublicationGuard::class)->assertTermOpen((int) $parent->academic_year_id, (int) $parent->academic_term_id, (int) $parent->class_section_id);
            $query = $this->marks($parent)->where('id', $this->id($mark));
            $record = (clone $query)->lock('for no key update nowait')->first();
            abort_if($record === null, 404);

            $score = $this->score($attributes['score'], $parent->maximum_score, 'score');
            if ($record->status === $attributes['status'] && $record->score === $score) {
                throw ValidationException::withMessages(['score' => 'A correction must change the recorded status or score.']);
            }

            DB::table('public.student_mark_corrections')->insert([
                'student_mark_id' => $record->id,
                'previous_status' => $record->status,
                'previous_score' => $record->score,
                'new_status' => $attributes['status'],
                'new_score' => $score,
                'reason' => $attributes['reason'],
                'corrected_by_user_id' => $actor,
            ]);
            $query->update(['status' => $attributes['status'], 'score' => $score, 'updated_at' => now()]);
            $record->status = $attributes['status'];
            $record->score = $score;

            return $record;
        });

        return $this->response($this->data($record));
    }

    public function corrections(Request $request, string $year, string $term, string $section, string $assessment, string $mark): JsonResponse
    {
        $parent = $this->assessment($year, $term, $section, $assessment);
        $record = $this->marks($parent)->find($this->id($mark));
        abort_if($record === null, 404);
        $query = DB::table('public.student_mark_corrections')->where('student_mark_id', $record->id);
        Keyset::apply($query, Keyset::parse($request)['after_id'], 'public.student_mark_corrections', ['id' => 'asc']);
        $records = $query->get([
            'id', 'previous_status', 'previous_score', 'new_status', 'new_score', 'reason', 'corrected_by_user_id', 'created_at',
        ]);

        return response()->json(Keyset::page($records, fn (object $row): array => (array) $row), 200, ['Cache-Control' => 'no-store, private']);
    }

    private function assessment(string $year, string $term, string $section, string $assessment, bool $write = false): object
    {
        $yearId = $this->id($year);
        $termId = $this->id($term);
        $sectionId = $this->id($section);
        $query = DB::table('public.assessments')->where([
            'academic_year_id' => $yearId,
            'academic_term_id' => $termId,
            'class_section_id' => $sectionId,
        ]);
        if ($write) {
            if (DB::scalar("select current_setting('transaction_isolation')") !== 'read committed') {
                throw new RuntimeException('Mark recording requires READ COMMITTED isolation.');
            }
            $yearRecord = DB::table('public.academic_years')->lock('for share nowait')->find($yearId);
            $termRecord = DB::table('public.academic_terms')->where('academic_year_id', $yearId)->lock('for share nowait')->find($termId);
            $sectionRecord = DB::table('public.class_sections')->where('academic_year_id', $yearId)->lock('for share nowait')->find($sectionId);
            abort_if($yearRecord === null || $termRecord === null || $sectionRecord === null, 404);
            abort_if($yearRecord->is_locked || $termRecord->is_locked, response()->json(['message' => 'The academic year or term is locked.'], 409));
            // Serialize the first mark with changes to the assessment's date or maximum score.
            $query->lock('for no key update nowait');
        }
        $record = $query->find($this->id($assessment));
        abort_if($record === null, 404);

        return $record;
    }

    private function marks(object $assessment): Builder
    {
        return DB::table('public.student_marks')->where('assessment_id', $assessment->id);
    }

    private function score(?string $score, string $maximum, string $field): ?string
    {
        if ($score === null) {
            return null;
        }
        $decimal = BigDecimal::of($score)->toScale(4);
        if ($decimal->isGreaterThan($maximum)) {
            throw ValidationException::withMessages([$field => 'The score must not exceed the assessment maximum.']);
        }

        return (string) $decimal;
    }

    private function id(string $id): int
    {
        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($value === false, 404);

        return $value;
    }

    private function data(object $record): array
    {
        return [
            'id' => $record->id,
            'student_id' => $record->student_id,
            'student_enrollment_id' => $record->student_enrollment_id,
            'status' => $record->status,
            'score' => $record->score,
        ];
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'no-store, private']);
    }
}
