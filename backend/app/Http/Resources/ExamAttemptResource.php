<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * An attempt with the exam's questions and the answers given. The teacher sees everything; the student sees their
 * answers, and the correct options, points and feedback only once the results are published and the attempt graded.
 *
 * @mixin ExamAttempt
 */
final class ExamAttemptResource extends JsonResource
{
    private bool $reveal = true;

    /** The student sees their own shuffled order; whoever runs the group grades in the exam's order. */
    private bool $shuffled = false;

    public static function forStudent(ExamAttempt $attempt): self
    {
        $resource = new self($attempt);
        $resource->reveal = $attempt->isGraded() && $attempt->exam->resultsPublished();
        $resource->shuffled = true;

        return $resource;
    }

    /**
     * The short form used in lists and rosters.
     *
     * @return array<string, mixed>
     */
    public static function summary(ExamAttempt $attempt, bool $published, bool $forTeacher = false): array
    {
        $visible = $forTeacher || ($published && $attempt->isGraded());

        return [
            'id' => $attempt->id,
            'status' => $attempt->status(),
            'started_at' => $attempt->started_at->toIso8601String(),
            'deadline_at' => $attempt->deadline_at->toIso8601String(),
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'score' => $visible ? $attempt->score : null,
            'graded_at' => $visible ? $attempt->graded_at?->toIso8601String() : null,
        ];
    }

    public function toArray(Request $request): array
    {
        $now = CarbonImmutable::now();
        $exam = $this->exam;
        $answers = $this->answers->keyBy('question_id');

        return [
            ...self::summary($this->resource, $exam->resultsPublished(), $this->reveal),
            'exam_id' => $this->exam_id,
            'student' => StudentSummary::of($this->student),
            'server_time' => $now->toIso8601String(),
            'remaining_seconds' => $this->isSubmitted() ? 0 : max(0, $now->diffInSeconds($this->deadline_at, false)),
            'auto_score' => $this->reveal ? $this->auto_score : null,
            'feedback' => $this->reveal ? $this->feedback : null,
            'graded_by' => $this->reveal && $this->grader !== null ? ['id' => $this->grader->id, 'name' => $this->grader->name] : null,
            'exam' => [
                'id' => $exam->id,
                'title' => $exam->title,
                'instructions' => $exam->instructions,
                'max_score' => $exam->max_score,
                'duration_minutes' => $exam->duration_minutes,
                'closes_at' => $exam->closes_at?->toIso8601String(),
                'results_published' => $exam->resultsPublished(),
                'attachments' => AttachmentResource::list($exam->attachments, $request),
            ],
            'questions' => $this->ordered($exam->questions, $exam->shuffle_questions, 'q')->map(fn (ExamQuestion $question): array => $this->question($question, $answers->get($question->id)))->values()->all(),
            'attachments' => AttachmentResource::list($this->attachments, $request),
        ];
    }

    /**
     * The student's own order: a stable shuffle drawn from the attempt's seed, so it never changes between loads.
     *
     * @template TItem of \Illuminate\Database\Eloquent\Model
     *
     * @param  Collection<int, TItem>  $items
     * @return Collection<int, TItem>
     */
    private function ordered(Collection $items, bool $shuffle, string $salt): Collection
    {
        if (! $this->shuffled || ! $shuffle || $this->shuffle_seed === null) {
            return $items->values();
        }

        return $items->sortBy(fn ($item): string => hash('sha256', $this->shuffle_seed.':'.$salt.':'.$item->getKey()))->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function question(ExamQuestion $question, ?ExamAnswer $answer): array
    {
        $correct = $question->correctOptionIds();
        $chosen = array_map('intval', $answer?->selected_option_ids ?? []);
        sort($chosen);

        return [
            'id' => $question->id,
            'position' => $question->position,
            'kind' => $question->kind->value,
            'body' => $question->body,
            'points' => $question->points,
            'options' => $this->ordered($question->options, $this->exam->shuffle_options, 'o'.$question->id)->map(fn ($option): array => [
                'id' => $option->id,
                'body' => $option->body,
                'is_correct' => $this->reveal ? $option->is_correct : null,
            ])->values()->all(),
            'answer' => [
                'option_ids' => $chosen,
                'text' => $answer?->text_answer,
                'points' => $this->reveal ? $answer?->points : null,
                'feedback' => $this->reveal ? $answer?->feedback : null,
                'is_correct' => $this->reveal && $question->kind->isAutomatic() ? ($chosen !== [] && $chosen === $correct) : null,
            ],
        ];
    }
}
