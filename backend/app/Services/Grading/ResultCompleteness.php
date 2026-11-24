<?php

namespace App\Services\Grading;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * What still blocks the publication of a section's term results.
 */
class ResultCompleteness
{
    /**
     * @return list<array<string, mixed>> Empty when the results can be published
     */
    public function problems(int $yearId, int $termId, int $sectionId): array
    {
        $section = DB::table('public.class_sections')->where('academic_year_id', $yearId)->where('id', $sectionId)->first();
        $assessments = DB::table('public.assessments')->where('academic_year_id', $yearId)->where('academic_term_id', $termId)
            ->where('class_section_id', $sectionId)->orderBy('id')->get(['id', 'subject_id', 'assessment_type_id']);
        $students = DB::table('public.student_enrollments')->where('academic_year_id', $yearId)->where('class_section_id', $sectionId)
            ->where('status', 'active')->pluck('student_id')->all();

        $problems = [];
        if ($assessments->isEmpty()) {
            $problems[] = ['code' => 'no_assessments', 'message' => 'The section has no assessments in this term.'];
        }
        if ($students === []) {
            $problems[] = ['code' => 'no_students', 'message' => 'The section has no active students.'];
        }

        $marked = DB::table('public.student_marks')->whereIn('assessment_id', $assessments->pluck('id'))->get(['assessment_id', 'student_id'])->groupBy('assessment_id');
        foreach ($assessments as $assessment) {
            $missing = array_values(array_diff($students, $marked->get($assessment->id, collect())->pluck('student_id')->all()));
            if ($missing !== []) {
                $problems[] = [
                    'code' => 'missing_marks', 'message' => 'Some students have no mark for this assessment.',
                    'assessment_id' => (string) $assessment->id, 'count' => count($missing),
                    'student_ids' => array_map('strval', array_slice($missing, 0, 20)),
                ];
            }
        }

        $weights = $section === null ? collect() : DB::table('public.assessment_weights')->where('academic_term_id', $termId)
            ->where('grade_level_id', $section->grade_level_id)->get(['subject_id', 'assessment_type_id', 'weight'])->groupBy('subject_id');
        foreach ($assessments->groupBy('subject_id') as $subjectId => $subjectAssessments) {
            $configured = $weights->get($subjectId);
            if ($configured === null) {
                continue;
            }
            $total = BigDecimal::sum(...$configured->pluck('weight')->all());
            if (! $total->isEqualTo(100)) {
                $problems[] = ['code' => 'weights_not_total_100', 'message' => 'The assessment weights of this subject must total 100.', 'subject_id' => (string) $subjectId, 'total' => (string) $total];
            }
            $weightedTypes = $configured->pluck('assessment_type_id')->all();
            foreach ($subjectAssessments as $assessment) {
                if (! in_array($assessment->assessment_type_id, $weightedTypes, true)) {
                    $problems[] = ['code' => 'assessment_without_weight', 'message' => 'The assessment type has no weight for this subject.', 'assessment_id' => (string) $assessment->id, 'subject_id' => (string) $subjectId];
                }
            }
        }

        return $problems;
    }
}
