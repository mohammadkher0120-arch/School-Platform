<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An attempt with the exam's questions and the answers given. The teacher sees everything; the student sees their
 * answers, and the correct options, points and feedback only once the results are published and the attempt graded.
 *
 * @mixin ExamAttempt
 */
final class ExamAttemptResource extends JsonResource
{
    private bool $reveal = true;

    public static function forStudent(ExamAttempt $attempt): self
    {
        $resource = new self($attempt);
        $resource->reveal = $attempt->isGraded() && $attempt->exam->resultsPublished();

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
            'questions' => $exam->questions->map(fn (ExamQuestion $question): array => $this->question($question, $answers->get($question->id)))->values()->all(),
            'attachments' => AttachmentResource::list($this->attachments, $request),
        ];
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
            'options' => $question->options->map(fn ($option): array => [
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
