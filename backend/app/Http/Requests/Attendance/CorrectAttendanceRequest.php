<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

final class CorrectAttendanceRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'status' => ['bail', 'required', 'string', Rule::enum(AttendanceStatus::class)],
            'reason' => ['bail', 'required', 'string', 'min:3', 'max:1000'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['reason'];
    }
}
