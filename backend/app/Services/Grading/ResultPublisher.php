<?php

namespace App\Services\Grading;

use App\Exceptions\DomainConflict;
use Illuminate\Support\Facades\DB;

/**
 * Freezes results into an immutable snapshot, and revokes a snapshot so that it can be replaced.
 * A section has at most one active publication per term and one for the year. The database refuses any change to a
 * published snapshot except its revocation.
 */
class ResultPublisher
{
    public function __construct(
        private readonly ScaleCatalog $scales,
        private readonly ResultEngine $engine,
        private readonly ResultCompleteness $completeness,
    ) {}

    public function publishTerm(int $yearId, int $termId, int $sectionId, ?int $scaleId, int $actorId): int
    {
        return DB::transaction(function () use ($yearId, $termId, $sectionId, $scaleId, $actorId): int {
            $this->lockScope($yearId, $termId, $sectionId);
            if ($this->completeness->problems($yearId, $termId, $sectionId) !== []) {
                throw new DomainConflict('The results are incomplete. Resolve the listed problems before publishing.');
            }
            $scale = $this->scales->snapshot($scaleId);
            $results = $this->engine->term($yearId, $termId, $sectionId, $scale);

            return $this->store($yearId, $termId, $sectionId, 'term', $scale, $results, $actorId);
        });
    }

    public function publishFinal(int $yearId, int $sectionId, ?int $scaleId, int $actorId): int
    {
        return DB::transaction(function () use ($yearId, $sectionId, $scaleId, $actorId): int {
            $this->lockScope($yearId, null, $sectionId);
            $terms = DB::table('public.academic_terms')->where('academic_year_id', $yearId)->orderBy('term_order')->pluck('id')->all();
            $active = DB::table('public.result_publications')->where('class_section_id', $sectionId)->where('academic_year_id', $yearId)
                ->where('kind', 'term')->where('status', 'published')->whereIn('academic_term_id', $terms)->orderBy('academic_term_id')->get();
            if ($terms === [] || $active->count() !== count($terms)) {
                throw new DomainConflict('Publish the results of every term before the final results.');
            }

            $perTerm = [];
            $enrollments = [];
            foreach ($active as $publication) {
                foreach (DB::table('public.result_student_totals')->where('result_publication_id', $publication->id)->get(['student_id', 'student_enrollment_id']) as $total) {
                    $enrollments[$total->student_id] = (int) $total->student_enrollment_id;
                }
                foreach (DB::table('public.result_subject_scores')->where('result_publication_id', $publication->id)->get(['student_id', 'subject_id', 'percentage']) as $score) {
                    $perTerm[$publication->id][$score->student_id][$score->subject_id] = ['percentage' => $score->percentage];
                }
            }
            $scale = $this->scales->snapshot($scaleId);

            return $this->store($yearId, null, $sectionId, 'final', $scale, $this->engine->final($perTerm, $enrollments, $scale), $actorId);
        });
    }

    public function revoke(int $publicationId, string $reason, int $actorId): void
    {
        DB::transaction(function () use ($publicationId, $reason, $actorId): void {
            $publication = DB::table('public.result_publications')->lockForUpdate()->find($publicationId);
            abort_if($publication === null, 404);
            if ($publication->status !== 'published') {
                throw new DomainConflict('The results are already revoked.');
            }
            if ($publication->kind === 'term' && DB::table('public.result_publications')->where('academic_year_id', $publication->academic_year_id)
                ->where('class_section_id', $publication->class_section_id)->where('kind', 'final')->where('status', 'published')->exists()) {
                throw new DomainConflict('Revoke the final results of the year first.');
            }
            DB::table('public.result_publications')->where('id', $publicationId)->update([
                'status' => 'revoked', 'revoked_at' => now(), 'revoked_by_user_id' => $actorId, 'revoke_reason' => $reason,
            ]);
        });
    }

    /**
     * Serialises publishing for one section and refuses a second active publication for the same scope.
     */
    private function lockScope(int $yearId, ?int $termId, int $sectionId): void
    {
        $section = DB::table('public.class_sections')->where('academic_year_id', $yearId)->where('id', $sectionId)->lockForUpdate()->first();
        abort_if($section === null, 404);
        if ($termId !== null) {
            abort_if(! DB::table('public.academic_terms')->where('academic_year_id', $yearId)->where('id', $termId)->exists(), 404);
        }
        $active = DB::table('public.result_publications')->where('academic_year_id', $yearId)->where('class_section_id', $sectionId)
            ->where('status', 'published')->when($termId === null, fn ($query) => $query->whereNull('academic_term_id'), fn ($query) => $query->where('academic_term_id', $termId))->exists();
        if ($active) {
            throw new DomainConflict('Results are already published for this scope. Revoke them before publishing again.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $results
     */
    private function store(int $yearId, ?int $termId, int $sectionId, string $kind, array $scale, array $results, int $actorId): int
    {
        $version = 1 + (int) DB::table('public.result_publications')->where('academic_year_id', $yearId)->where('class_section_id', $sectionId)
            ->when($termId === null, fn ($query) => $query->whereNull('academic_term_id'), fn ($query) => $query->where('academic_term_id', $termId))->max('version');
        $id = (int) DB::table('public.result_publications')->insertGetId([
            'academic_year_id' => $yearId, 'academic_term_id' => $termId, 'class_section_id' => $sectionId, 'kind' => $kind, 'version' => $version,
            'grading_scale_id' => $scale['id'], 'scale_snapshot' => json_encode($scale, JSON_THROW_ON_ERROR), 'pass_percentage' => $scale['pass_percentage'],
            'students_count' => count($results), 'published_by_user_id' => $actorId,
        ]);

        $totals = [];
        $subjects = [];
        foreach ($results as $studentId => $row) {
            $totals[] = [
                'result_publication_id' => $id, 'student_id' => $studentId, 'student_enrollment_id' => $row['enrollment_id'],
                'average_percentage' => $row['average'], 'letter' => $row['letter'], 'passed' => $row['passed'], 'rank' => $row['rank'], 'subjects_count' => $row['subjects_count'],
            ];
            foreach ($row['subjects'] as $subjectId => $subject) {
                $subjects[] = [
                    'result_publication_id' => $id, 'student_id' => $studentId, 'subject_id' => $subjectId, 'percentage' => $subject['percentage'],
                    'letter' => $subject['letter'], 'passed' => $subject['passed'], 'breakdown' => json_encode($subject['breakdown'], JSON_THROW_ON_ERROR),
                ];
            }
        }
        foreach (array_chunk($totals, 500) as $chunk) {
            DB::table('public.result_student_totals')->insert($chunk);
        }
        foreach (array_chunk($subjects, 500) as $chunk) {
            DB::table('public.result_subject_scores')->insert($chunk);
        }

        return $id;
    }
}
