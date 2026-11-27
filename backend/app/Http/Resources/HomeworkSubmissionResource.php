<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\HomeworkSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HomeworkSubmission
 */
final class HomeworkSubmissionResource extends JsonResource
{
    /** A student sees their grade only once the results of the homework are published. */
    private bool $hideResult = false;

    public static function forStudent(HomeworkSubmission $submission, bool $published): self
    {
        $resource = new self($submission);
        $resource->hideResult = ! $published;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'assignment_id' => $this->assignment_id,
            'student_id' => $this->student_id,
            'student' => $this->whenLoaded('student', fn (): array => StudentSummary::of($this->student)),
            'assignment' => $this->whenLoaded('assignment', fn (): array => [
                'id' => $this->assignment->id,
                'title' => $this->assignment->title,
                'due_at' => $this->assignment->due_at->toIso8601String(),
                'max_score' => $this->assignment->max_score,
                'results_published' => $this->assignment->resultsPublished(),
                'group' => $this->assignment->relationLoaded('group')
                    ? ['id' => $this->assignment->group->id, 'name' => $this->assignment->group->name]
                    : null,
            ]),
            'body' => $this->body,
            'attachments' => $this->whenLoaded('attachments', fn (): array => AttachmentResource::list($this->attachments, $request)),
            'submitted_at' => $this->submitted_at->toIso8601String(),
            'is_late' => $this->is_late,
            // Locked once graded, even while the grade itself is still hidden from the student.
            'is_locked' => $this->isGraded(),
            'score' => $this->hideResult ? null : $this->score,
            'feedback' => $this->hideResult ? null : $this->feedback,
            'graded_at' => $this->hideResult ? null : $this->graded_at?->toIso8601String(),
            'graded_by' => $this->hideResult ? null : $this->whenLoaded('grader', fn (): ?array => $this->grader === null ? null : ['id' => $this->grader->id, 'name' => $this->grader->name]),
        ];
    }
}
