<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HomeworkAssignment
 */
final class HomeworkAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group_id' => $this->group_id,
            'group' => $this->whenLoaded('group', fn (): array => ['id' => $this->group->id, 'name' => $this->group->name]),
            'title' => $this->title,
            'description' => $this->description,
            'attachments' => $this->whenLoaded('attachments', fn (): array => AttachmentResource::list($this->attachments, $request)),
            'due_at' => $this->due_at->toIso8601String(),
            'max_score' => $this->max_score,
            'allow_late' => $this->allow_late,
            'is_open' => $this->acceptsSubmissionsAt(CarbonImmutable::now()),
            'results_published' => $this->resultsPublished(),
            'results_published_at' => $this->results_published_at?->toIso8601String(),
            'submissions_count' => $this->whenCounted('submissions'),
            'graded_count' => $this->whenCounted('graded_count', fn (): int => (int) $this->graded_count),
            // Present when a student lists homework: their own submission and where it stands.
            'my_submission' => $this->whenLoaded('submissions', function () use ($request): ?array {
                $own = $this->submissions->first();

                return $own === null ? null : HomeworkSubmissionResource::forStudent($own, $this->resultsPublished())->resolve($request);
            }),
            'my_state' => $this->whenLoaded('submissions', fn (): string => $this->stateFor($this->submissions->first())),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * graded (and published), submitted, pending (still open) or missed (closed without a submission).
     */
    private function stateFor(?HomeworkSubmission $submission): string
    {
        return match (true) {
            $submission?->isGraded() === true && $this->resultsPublished() => 'graded',
            $submission !== null => 'submitted',
            $this->acceptsSubmissionsAt(CarbonImmutable::now()) => 'pending',
            default => 'missed',
        };
    }
}
