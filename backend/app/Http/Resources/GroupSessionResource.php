<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\GroupSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GroupSession
 */
final class GroupSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group_id' => $this->group_id,
            'session_date' => $this->session_date->toDateString(),
            'topic' => $this->topic,
            'records_count' => $this->whenCounted('records'),
            // Present when a student lists sessions: their own record, or null when none was taken.
            'my_record' => $this->whenLoaded('records', function (): ?array {
                $own = $this->records->first();

                return $own === null ? null : (new AttendanceRecordResource($own))->resolve();
            }),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
