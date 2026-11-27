<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Exam;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An exam. For a student (whose own mark and attempt are loaded), results appear only once published and the exam
 * paper only once the exam opened; whoever runs the group gets the counts.
 *
 * @mixin Exam
 */
final class ExamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $now = CarbonImmutable::now();
        $forStudent = $this->relationLoaded('attempts') && $this->relationLoaded('marks');
        $published = $this->resultsPublished();
        $paperVisible = ! $forStudent || ($this->opens_at !== null && $now->greaterThanOrEqualTo($this->opens_at));

        return [
            'id' => $this->id,
            'group_id' => $this->group_id,
            'group' => $this->whenLoaded('group', fn (): array => ['id' => $this->group->id, 'name' => $this->group->name]),
            'title' => $this->title,
            'mode' => $this->mode->value,
            'exam_date' => $this->exam_date->toDateString(),
            'max_score' => $this->max_score,
            'instructions' => $this->instructions,
            'opens_at' => $this->opens_at?->toIso8601String(),
            'closes_at' => $this->closes_at?->toIso8601String(),
            'duration_minutes' => $this->duration_minutes,
            'shuffle_questions' => $this->shuffle_questions,
            'shuffle_options' => $this->shuffle_options,
            'is_open' => $this->isOpenAt($now),
            'results_published' => $published,
            'results_published_at' => $this->results_published_at?->toIso8601String(),
            'attachments' => $this->whenLoaded('attachments', fn (): array => $paperVisible ? AttachmentResource::list($this->attachments, $request) : []),
            'questions_count' => $this->whenCounted('questions'),
            'marks_count' => $this->when(! $forStudent, fn () => $this->whenCounted('marks')),
            'attempts_count' => $this->when(! $forStudent, fn () => $this->whenCounted('attempts')),
            'graded_attempts_count' => $this->when(! $forStudent, fn () => $this->whenCounted('graded_attempts_count', fn (): int => (int) $this->graded_attempts_count)),
            // Present for a student: their own mark (offline) once published, and their attempt (online).
            'my_mark' => $this->when($forStudent, function () use ($request, $published): ?array {
                $own = $this->marks->first();

                return $own === null || ! $published ? null : (new ExamMarkResource($own))->resolve($request);
            }),
            'my_attempt' => $this->when($forStudent, function () use ($published): ?array {
                $own = $this->attempts->first();

                return $own === null ? null : ExamAttemptResource::summary($own, $published);
            }),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
