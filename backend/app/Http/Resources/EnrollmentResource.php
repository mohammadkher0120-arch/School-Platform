<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Enrollment
 */
final class EnrollmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group_id' => $this->group_id,
            'student_id' => $this->student_id,
            'student' => $this->whenLoaded('student', fn (): array => [
                'id' => $this->student->id,
                'student_number' => $this->student->student_number,
                'full_name' => $this->student->full_name,
            ]),
            'group' => $this->whenLoaded('group', fn (): array => [
                'id' => $this->group->id,
                'name' => $this->group->name,
                'course_name' => $this->group->relationLoaded('course') ? $this->group->course->name : null,
            ]),
            'agreed_price' => $this->agreed_price,
            'status' => $this->status->value,
            'enrolled_at' => $this->enrolled_at->toDateString(),
            'withdrawn_at' => $this->withdrawn_at?->toDateString(),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
