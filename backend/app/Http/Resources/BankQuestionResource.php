<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\BankQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BankQuestion
 */
final class BankQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course' => $this->whenLoaded('course', fn (): array => ['id' => $this->course->id, 'code' => $this->course->code, 'name' => $this->course->name]),
            'kind' => $this->kind->value,
            'body' => $this->body,
            'points' => $this->points,
            'options' => $this->options,
            'created_by' => $this->whenLoaded('creator', fn (): array => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'can_edit' => $request->user()?->can('update', $this->resource) ?? false,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
