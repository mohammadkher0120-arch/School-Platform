<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\PublishResultsRequest;
use App\Http\Requests\RevokeResultsRequest;
use App\Jobs\NotifyResultsPublished;
use App\Services\Grading\ResultCompleteness;
use App\Services\Grading\ResultEngine;
use App\Services\Grading\ResultPublisher;
use App\Services\Grading\ScaleCatalog;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Term and final results of a section: completeness check, live preview, immutable publication and revocation.
 * Routes with a {term} work on term results. Routes without one work on the final results of the academic year.
 */
class ResultController extends Controller
{
    use RespondsWithJson;

    public function __construct(
        private readonly ResultPublisher $publisher,
        private readonly ResultEngine $engine,
        private readonly ResultCompleteness $completeness,
        private readonly ScaleCatalog $scales,
    ) {}

    public function completeness(Request $request, string $year, string $term, string $section): JsonResponse
    {
        $this->listQuery($request);
        [$yearId, $termId, $sectionId] = $this->scope($year, $term, $section);
        $problems = $this->completeness->problems($yearId, $termId, $sectionId);

        return $this->respond(['complete' => $problems === [], 'problems' => $problems]);
    }

    public function preview(Request $request, string $year, string $term, string $section): JsonResponse
    {
        $filters = $this->listQuery($request, ['grading_scale_id' => 'id']);
        [$yearId, $termId, $sectionId] = $this->scope($year, $term, $section);
        $scale = $this->scales->snapshot($filters['grading_scale_id'] === null ? null : (int) $filters['grading_scale_id']);
        $results = $this->engine->term($yearId, $termId, $sectionId, $scale);
        ksort($results);
        $rows = collect($results)->filter(fn (array $row): bool => $filters['after_id'] === null || $row['student_id'] > $filters['after_id'])
            ->take(self::PAGE_SIZE + 1)->map(fn (array $row): object => (object) (['id' => $row['student_id']] + $row))->values();

        return $this->page($rows, fn (object $row): array => $this->liveStudent((array) $row));
    }

    public function publish(PublishResultsRequest $request, string $year, string $term, string $section): JsonResponse
    {
        return $this->publishScope($request, $year, $section, $term);
    }

    public function publishFinal(PublishResultsRequest $request, string $year, string $section): JsonResponse
    {
        return $this->publishScope($request, $year, $section, null);
    }

    public function revoke(RevokeResultsRequest $request, string $year, string $term, string $section, string $publication): JsonResponse
    {
        return $this->revokeScope($request, $year, $section, $publication, $term);
    }

    public function revokeFinal(RevokeResultsRequest $request, string $year, string $section, string $publication): JsonResponse
    {
        return $this->revokeScope($request, $year, $section, $publication, null);
    }

    public function publications(Request $request, string $year, string $term, string $section): JsonResponse
    {
        return $this->publicationsScope($request, $year, $section, $term);
    }

    public function publicationsFinal(Request $request, string $year, string $section): JsonResponse
    {
        return $this->publicationsScope($request, $year, $section, null);
    }

    public function current(Request $request, string $year, string $term, string $section): JsonResponse
    {
        return $this->currentScope($request, $year, $section, $term);
    }

    public function currentFinal(Request $request, string $year, string $section): JsonResponse
    {
        return $this->currentScope($request, $year, $section, null);
    }

    public function show(Request $request, string $year, string $term, string $section, string $publication): JsonResponse
    {
        return $this->students($request, $this->find($year, $section, $publication, $term));
    }

    public function showFinal(Request $request, string $year, string $section, string $publication): JsonResponse
    {
        return $this->students($request, $this->find($year, $section, $publication, null));
    }

    private function publishScope(PublishResultsRequest $request, string $year, string $section, ?string $term): JsonResponse
    {
        $scaleId = $request->validated('grading_scale_id');
        $scaleId = $scaleId === null ? null : (int) $scaleId;
        $actor = $request->user('web')->getAuthIdentifier();
        $yearId = $this->identifier($year);
        $sectionId = $this->identifier($section);

        if ($term !== null) {
            $termId = $this->identifier($term);
            $problems = $this->completeness->problems($yearId, $termId, $sectionId);
            if ($problems !== []) {
                return response()->json(['message' => 'The results are incomplete. Resolve the listed problems before publishing.', 'problems' => $problems], 409, ['Cache-Control' => 'no-store, private']);
            }
            $id = $this->publisher->publishTerm($yearId, $termId, $sectionId, $scaleId, $actor);
        } else {
            $id = $this->publisher->publishFinal($yearId, $sectionId, $scaleId, $actor);
        }
        NotifyResultsPublished::dispatch($id);

        return $this->respond($this->publication(DB::table('public.result_publications')->find($id)), 201);
    }

    private function revokeScope(RevokeResultsRequest $request, string $year, string $section, string $publication, ?string $term): JsonResponse
    {
        $record = $this->find($year, $section, $publication, $term);
        $this->publisher->revoke((int) $record->id, $request->validated('reason'), $request->user('web')->getAuthIdentifier());

        return $this->respond($this->publication(DB::table('public.result_publications')->find($record->id)));
    }

    private function publicationsScope(Request $request, string $year, string $section, ?string $term): JsonResponse
    {
        $filters = $this->listQuery($request);
        $query = $this->scopeQuery($year, $section, $term);
        Keyset::apply($query, $filters['after_id'], 'public.result_publications', ['id' => 'desc']);

        return $this->page($query->get(), $this->publication(...));
    }

    private function currentScope(Request $request, string $year, string $section, ?string $term): JsonResponse
    {
        $record = $this->scopeQuery($year, $section, $term)->where('status', 'published')->first();
        abort_if($record === null, 404);

        return $this->students($request, $record);
    }

    private function students(Request $request, object $publication): JsonResponse
    {
        $filters = $this->listQuery($request);
        $query = DB::table('public.result_student_totals')->where('result_publication_id', $publication->id);
        Keyset::apply($query, $filters['after_id'], 'public.result_student_totals', ['id' => 'asc']);
        $totals = $query->get();
        $page = $totals->take(self::PAGE_SIZE);
        $subjects = DB::table('public.result_subject_scores')->where('result_publication_id', $publication->id)
            ->whereIn('student_id', $page->pluck('student_id'))->orderBy('subject_id')->get()->groupBy('student_id');

        $body = Keyset::page($totals, fn (object $total): array => [
            'student_id' => (string) $total->student_id, 'enrollment_id' => (string) $total->student_enrollment_id,
            'average_percentage' => $total->average_percentage, 'letter' => $total->letter, 'passed' => (bool) $total->passed,
            'rank' => $total->rank, 'subjects_count' => $total->subjects_count,
            'subjects' => $subjects->get($total->student_id, collect())->map(fn (object $score): array => [
                'subject_id' => (string) $score->subject_id, 'percentage' => $score->percentage, 'letter' => $score->letter,
                'passed' => $score->passed === null ? null : (bool) $score->passed, 'breakdown' => json_decode($score->breakdown, true),
            ])->values()->all(),
        ]);

        return response()->json(['data' => ['publication' => $this->publication($publication), 'students' => $body['data']], 'meta' => $body['meta']], 200, ['Cache-Control' => 'no-store, private']);
    }

    private function scopeQuery(string $year, string $section, ?string $term)
    {
        $yearId = $this->identifier($year);
        $sectionId = $this->identifier($section);
        abort_unless(DB::table('public.class_sections')->where('academic_year_id', $yearId)->where('id', $sectionId)->exists(), 404);
        $query = DB::table('public.result_publications')->where('academic_year_id', $yearId)->where('class_section_id', $sectionId);
        if ($term === null) {
            return $query->where('kind', 'final');
        }

        return $query->where('kind', 'term')->where('academic_term_id', $this->identifier($term));
    }

    private function find(string $year, string $section, string $publication, ?string $term): object
    {
        $record = $this->scopeQuery($year, $section, $term)->where('id', $this->identifier($publication))->first();
        abort_if($record === null, 404);

        return $record;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function scope(string $year, string $term, string $section): array
    {
        $yearId = $this->identifier($year);
        $termId = $this->identifier($term);
        $sectionId = $this->identifier($section);
        abort_unless(DB::table('public.academic_terms')->where('academic_year_id', $yearId)->where('id', $termId)->exists()
            && DB::table('public.class_sections')->where('academic_year_id', $yearId)->where('id', $sectionId)->exists(), 404);

        return [$yearId, $termId, $sectionId];
    }

    private function publication(object $row): array
    {
        return [
            'id' => (string) $row->id, 'kind' => $row->kind, 'version' => $row->version, 'status' => $row->status,
            'academic_year_id' => (string) $row->academic_year_id, 'academic_term_id' => $row->academic_term_id === null ? null : (string) $row->academic_term_id,
            'class_section_id' => (string) $row->class_section_id, 'grading_scale_id' => (string) $row->grading_scale_id,
            'pass_percentage' => $row->pass_percentage, 'scale' => json_decode($row->scale_snapshot, true), 'students_count' => $row->students_count,
            'published_at' => CarbonImmutable::parse($row->published_at)->toIso8601String(),
            'revoked_at' => $row->revoked_at === null ? null : CarbonImmutable::parse($row->revoked_at)->toIso8601String(),
            'revoke_reason' => $row->revoke_reason,
        ];
    }

    private function liveStudent(array $row): array
    {
        return [
            'student_id' => (string) $row['student_id'], 'enrollment_id' => (string) $row['enrollment_id'], 'average_percentage' => $row['average'],
            'letter' => $row['letter'], 'passed' => $row['passed'], 'rank' => $row['rank'], 'subjects_count' => $row['subjects_count'],
            'subjects' => array_map(fn (int $subjectId, array $subject): array => ['subject_id' => (string) $subjectId] + $subject, array_keys($row['subjects']), $row['subjects']),
        ];
    }
}
