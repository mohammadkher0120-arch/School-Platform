<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AttendanceCorrection;
use App\Models\ExamMarkCorrection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One entry of a correction history: what changed, why, who changed it and when.
 *
 * @mixin AttendanceCorrection|ExamMarkCorrection
 */
final class CorrectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isAttendance = $this->resource instanceof AttendanceCorrection;

        return [
            'id' => $this->id,
            'old_value' => $isAttendance ? $this->old_status : $this->old_score,
            'new_value' => $isAttendance ? $this->new_status : $this->new_score,
            'reason' => $this->reason,
            'corrected_by' => $this->whenLoaded('corrector', fn (): array => ['id' => $this->corrector->id, 'name' => $this->corrector->name]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
