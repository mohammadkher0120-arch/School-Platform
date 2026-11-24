<?php

namespace App\Services\Grading;

use App\Exceptions\DomainConflict;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Exact decimal result calculation for a section.
 *
 * Subject percentage in a term:
 *  - with assessment weights for the subject: the weighted mean of the percentage of each weighted type, over the
 *    types that have assessments (weights are renormalised, so a partly assessed term stays proportional);
 *  - without weights: total points divided by total maximum points.
 * An absent student scores zero for that assessment. A missing mark is left out and reported by the completeness check.
 * The student average is the mean of the subject percentages. A student passes when every subject and the average
 * reach the pass percentage. Ranks are standard competition ranks by average, so ties share a rank.
 */
class ResultEngine
{
    public function __construct(private readonly ScaleCatalog $scales) {}

    /**
     * Live (unpublished) term results of a section.
     *
     * @param  array{pass_percentage: string, bands: list<array<string, mixed>>}  $scale
     * @return array<int, array<string, mixed>> Student results by student id
     */
    public function term(int $yearId, int $termId, int $sectionId, array $scale): array
    {
        $section = DB::table('public.class_sections')->where('academic_year_id', $yearId)->where('id', $sectionId)->first();
        if ($section === null) {
            throw new DomainConflict('The class section does not exist in this academic year.');
        }
        $assessments = DB::table('public.assessments')->where('academic_year_id', $yearId)->where('academic_term_id', $termId)
            ->where('class_section_id', $sectionId)->get(['id', 'subject_id', 'assessment_type_id', 'maximum_score']);
        $marks = DB::table('public.student_marks')->whereIn('assessment_id', $assessments->pluck('id'))
            ->get(['assessment_id', 'student_id', 'student_enrollment_id', 'status', 'score']);
        $weights = DB::table('public.assessment_weights')->where('academic_term_id', $termId)->where('grade_level_id', $section->grade_level_id)
            ->get(['subject_id', 'assessment_type_id', 'weight'])->groupBy('subject_id');

        $enrollments = DB::table('public.student_enrollments')->where('academic_year_id', $yearId)->where('class_section_id', $sectionId)
            ->where('status', 'active')->pluck('id', 'student_id')->all();
        foreach ($marks as $mark) {
            $enrollments[$mark->student_id] ??= $mark->student_enrollment_id;
        }

        $marksByStudent = $marks->groupBy('student_id');
        $bySubject = $assessments->groupBy('subject_id');
        $subjectScores = [];
        foreach ($enrollments as $studentId => $enrollmentId) {
            $own = $marksByStudent->get($studentId, collect())->keyBy('assessment_id');
            foreach ($bySubject as $subjectId => $subjectAssessments) {
                $subjectScores[$studentId][$subjectId] = $this->subject($subjectAssessments, $own, $weights->get($subjectId));
            }
        }

        return $this->assemble($subjectScores, $enrollments, $scale);
    }

    /**
     * Final year results: the mean of each subject's percentages over the published terms.
     *
     * @param  array<int, array<int, array{percentage: string|null}>>  $perTerm  Subject percentages by student, per term
     * @param  array<int, int>  $enrollments  Enrollment ids by student id
     * @return array<int, array<string, mixed>>
     */
    public function final(array $perTerm, array $enrollments, array $scale): array
    {
        $collected = [];
        foreach ($perTerm as $students) {
            foreach ($students as $studentId => $subjects) {
                foreach ($subjects as $subjectId => $score) {
                    if ($score['percentage'] !== null) {
                        $collected[$studentId][$subjectId][] = $score['percentage'];
                    }
                }
            }
        }
        $subjectScores = [];
        foreach ($enrollments as $studentId => $ignored) {
            foreach ($collected[$studentId] ?? [] as $subjectId => $values) {
                $mean = BigDecimal::sum(...$values)->dividedBy(count($values), 4, RoundingMode::HalfUp);
                $subjectScores[$studentId][$subjectId] = ['percentage' => (string) $mean, 'breakdown' => ['mode' => 'terms', 'term_percentages' => $values]];
            }
        }

        return $this->assemble($subjectScores, $enrollments, $scale);
    }

    /**
     * @param  Collection<int, object>  $assessments
     * @param  Collection<int, object>  $marks  The student's marks by assessment id
     * @param  Collection<int, object>|null  $weights
     * @return array{percentage: string|null, breakdown: array<string, mixed>}
     */
    private function subject($assessments, $marks, $weights): array
    {
        $points = static fn (object $assessment): ?array => ($mark = $marks->get($assessment->id)) === null ? null
            : [BigDecimal::of($mark->status === 'graded' ? $mark->score : '0'), BigDecimal::of($assessment->maximum_score)];

        if ($weights === null || $weights->isEmpty()) {
            $earned = BigDecimal::zero();
            $possible = BigDecimal::zero();
            foreach ($assessments as $assessment) {
                if (($pair = $points($assessment)) !== null) {
                    $earned = $earned->plus($pair[0]);
                    $possible = $possible->plus($pair[1]);
                }
            }

            return [
                'percentage' => $possible->isZero() ? null : (string) $earned->multipliedBy(100)->dividedBy($possible, 4, RoundingMode::HalfUp),
                'breakdown' => ['mode' => 'points', 'points' => (string) $earned, 'maximum' => (string) $possible],
            ];
        }

        $weightByType = $weights->pluck('weight', 'assessment_type_id');
        $sum = BigDecimal::zero();
        $weightTotal = BigDecimal::zero();
        $types = [];
        foreach ($assessments->groupBy('assessment_type_id') as $typeId => $typed) {
            if (! $weightByType->has($typeId)) {
                continue;
            }
            $earned = BigDecimal::zero();
            $possible = BigDecimal::zero();
            foreach ($typed as $assessment) {
                if (($pair = $points($assessment)) !== null) {
                    $earned = $earned->plus($pair[0]);
                    $possible = $possible->plus($pair[1]);
                }
            }
            if ($possible->isZero()) {
                continue;
            }
            $weight = BigDecimal::of($weightByType->get($typeId));
            $percentage = $earned->multipliedBy(100)->dividedBy($possible, 6, RoundingMode::HalfUp);
            $sum = $sum->plus($weight->multipliedBy($percentage));
            $weightTotal = $weightTotal->plus($weight);
            $types[] = ['assessment_type_id' => (int) $typeId, 'weight' => (string) $weight, 'points' => (string) $earned, 'maximum' => (string) $possible, 'percentage' => (string) $percentage];
        }

        return [
            'percentage' => $weightTotal->isZero() ? null : (string) $sum->dividedBy($weightTotal, 4, RoundingMode::HalfUp),
            'breakdown' => ['mode' => 'weighted', 'types' => $types],
        ];
    }

    /**
     * Letters, pass flags, averages and ranks from per-subject percentages.
     *
     * @param  array<int, array<int, array{percentage: string|null, breakdown: array<string, mixed>}>>  $subjectScores
     * @param  array<int, int>  $enrollments
     * @return array<int, array<string, mixed>>
     */
    private function assemble(array $subjectScores, array $enrollments, array $scale): array
    {
        $pass = BigDecimal::of($scale['pass_percentage']);
        $results = [];
        foreach ($enrollments as $studentId => $enrollmentId) {
            $subjects = [];
            $values = [];
            $allPassed = true;
            foreach ($subjectScores[$studentId] ?? [] as $subjectId => $score) {
                if ($score['percentage'] === null) {
                    $subjects[$subjectId] = ['percentage' => null, 'letter' => null, 'passed' => null, 'breakdown' => $score['breakdown']];

                    continue;
                }
                $percentage = BigDecimal::of($score['percentage']);
                $passed = $percentage->isGreaterThanOrEqualTo($pass);
                $allPassed = $allPassed && $passed;
                $values[] = $percentage;
                $subjects[$subjectId] = [
                    'percentage' => $score['percentage'], 'letter' => $this->scales->bandFor($scale['bands'], $percentage)['label'] ?? null,
                    'passed' => $passed, 'breakdown' => $score['breakdown'],
                ];
            }
            $average = $values === [] ? null : BigDecimal::sum(...$values)->dividedBy(count($values), 4, RoundingMode::HalfUp);
            $results[$studentId] = [
                'student_id' => $studentId, 'enrollment_id' => (int) $enrollmentId, 'subjects' => $subjects,
                'average' => $average === null ? null : (string) $average,
                'letter' => $average === null ? null : ($this->scales->bandFor($scale['bands'], $average)['label'] ?? null),
                'passed' => $average !== null && $allPassed && $average->isGreaterThanOrEqualTo($pass),
                'rank' => null, 'subjects_count' => count($values),
            ];
        }

        return $this->rank($results);
    }

    /**
     * @param  array<int, array<string, mixed>>  $results
     * @return array<int, array<string, mixed>>
     */
    private function rank(array $results): array
    {
        $ranked = array_filter($results, static fn (array $row): bool => $row['average'] !== null);
        uasort($ranked, static fn (array $a, array $b): int => BigDecimal::of($b['average'])->compareTo($a['average']) ?: $a['student_id'] <=> $b['student_id']);
        $position = 0;
        $previous = null;
        $rank = 0;
        foreach ($ranked as $studentId => $row) {
            $position++;
            if ($previous === null || ! BigDecimal::of($row['average'])->isEqualTo($previous)) {
                $rank = $position;
                $previous = $row['average'];
            }
            $results[$studentId]['rank'] = $rank;
        }

        return $results;
    }
}
