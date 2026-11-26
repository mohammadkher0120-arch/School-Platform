<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Group
 */
final class GroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'course_id' => $this->course_id,
            'course' => $this->whenLoaded('course', fn (): array => [
                'id' => $this->course->id,
                'code' => $this->course->code,
                'name' => $this->course->name,
            ]),
            'teacher_id' => $this->teacher_id,
            'teacher' => $this->whenLoaded('teacher', fn (): array => [
                'id' => $this->teacher->id,
                'full_name' => $this->teacher->full_name,
            ]),
            'capacity' => $this->capacity,
            'active_enrollments_count' => $this->whenCounted('activeEnrollments'),
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'schedule_days' => $this->schedule_days,
            'start_time' => substr($this->start_time, 0, 5),
            'end_time' => substr($this->end_time, 0, 5),
            'room_name' => $this->room_name,
            'status' => $this->status->value,
            // Present on the group detail: the room every member (and a moderator) opens from the group page.
            'conversation_id' => $this->whenLoaded('conversation', fn (): ?int => $this->conversation?->id),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
