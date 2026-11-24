<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\ReplaceAssessmentWeightsRequest;
use App\Services\Grading\PublicationGuard;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The weight of each assessment type in the final percentage of one subject, per term and grade.
 * A subject without weights is graded by total points. With weights they must total exactly 100.
 */
class AssessmentWeightController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly PublicationGuard $guard) {}

    public function index(Request $request, string $year, string $term, string $grade): JsonResponse
    {
        $filters = $this->listQuery($request, ['subject_id' => 'id']);
        [$yearId, $termId, $gradeId] = $this->scope($year, $term, $grade);
        $query = DB::table('public.assessment_weights')->where('academic_term_id', $termId)->where('grade_level_id', $gradeId);
        if ($filters['subject_id'] !== null) {
            $query->where('subject_id', (int) $filters['subject_id']);
        }
        Keyset::apply($query, $filters['after_id'], 'public.assessment_weights', ['id' => 'asc']);

        return $this->page($query->get(), $this->present(...));
    }

    public function replace(ReplaceAssessmentWeightsRequest $request, string $year, string $term, string $grade, string $subject): JsonResponse
    {
        $weights = $request->validated('weights');
        $subjectId = $this->identifier($subject);
        $rows = DB::transaction(function () use ($year, $term, $grade, $subjectId, $weights): array {
            [$yearId, $termId, $gradeId] = $this->scope($year, $term, $grade, lock: true);
            $this->guard->assertTermOpen($yearId, $termId);
            abort_unless(DB::table('public.curriculum_subjects')->where(['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'subject_id' => $subjectId])->exists(), 404);
            $types = array_column($weights, 'assessment_type_id');
            if ($types !== [] && DB::table('public.assessment_types')->whereIn('id', $types)->where('is_active', true)->count() !== count($types)) {
                $this->conflict('Every assessment type must exist and be active.');
            }
            DB::table('public.assessment_weights')->where(['academic_term_id' => $termId, 'grade_level_id' => $gradeId, 'subject_id' => $subjectId])->delete();
            foreach ($weights as $weight) {
                DB::table('public.assessment_weights')->insert([
                    'academic_year_id' => $yearId, 'academic_term_id' => $termId, 'grade_level_id' => $gradeId, 'subject_id' => $subjectId,
                    'assessment_type_id' => $weight['assessment_type_id'], 'weight' => $weight['weight'],
                ]);
            }

            return DB::table('public.assessment_weights')->where(['academic_term_id' => $termId, 'grade_level_id' => $gradeId, 'subject_id' => $subjectId])->orderBy('id')->get()->all();
        });

        return $this->respond(array_map($this->present(...), $rows));
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function scope(string $year, string $term, string $grade, bool $lock = false): array
    {
        $yearId = $this->identifier($year);
        $termId = $this->identifier($term);
        $gradeId = $this->identifier($grade);
        $yearRow = DB::table('public.academic_years')->where('id', $yearId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $termRow = DB::table('public.academic_terms')->where('academic_year_id', $yearId)->where('id', $termId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_if($yearRow === null || $termRow === null || ! DB::table('public.grade_levels')->where('id', $gradeId)->exists(), 404);
        if ($lock && ($yearRow->is_locked || $termRow->is_locked)) {
            $this->conflict('The academic year or term is locked.');
        }

        return [$yearId, $termId, $gradeId];
    }

    private function present(object $row): array
    {
        return [
            'id' => (string) $row->id, 'subject_id' => (string) $row->subject_id,
            'assessment_type_id' => (string) $row->assessment_type_id, 'weight' => $row->weight,
        ];
    }
}
