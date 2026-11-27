<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ExamQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A question with its options, correct options included: for whoever runs the group.
 *
 * @mixin ExamQuestion
 */
final class ExamQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            'kind' => $this->kind->value,
            'body' => $this->body,
            'points' => $this->points,
            'options' => $this->options->map(static fn ($option): array => [
                'id' => $option->id,
                'body' => $option->body,
                'is_correct' => $option->is_correct,
            ])->values()->all(),
        ];
    }
}
