<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Teacher
 */
final class TeacherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'phone' => $this->phone,
            'specialization' => $this->specialization,
            'is_active' => $this->is_active,
            'user_id' => $this->user_id,
            'email' => $this->whenLoaded('user', fn (): ?string => $this->user?->email),
            'groups_count' => $this->whenCounted('groups'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
