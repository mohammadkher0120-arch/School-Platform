<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Exam
 */
final class ExamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group_id' => $this->group_id,
            'title' => $this->title,
            'exam_date' => $this->exam_date->toDateString(),
            'max_score' => $this->max_score,
            'marks_count' => $this->whenCounted('marks'),
            // Present when a student lists exams: their own mark, or null when none was recorded.
            'my_mark' => $this->whenLoaded('marks', function (): ?array {
                $own = $this->marks->first();

                return $own === null ? null : (new ExamMarkResource($own))->resolve();
            }),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
