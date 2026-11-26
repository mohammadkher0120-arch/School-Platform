<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

final class RecordAttendanceRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'records' => ['bail', 'required', 'array', 'list', 'min:1', 'max:500'],
            'records.*' => ['bail', 'required', 'array:student_id,status,note'],
            'records.*.student_id' => ['bail', 'required', 'integer', 'min:1', 'distinct'],
            'records.*.status' => ['bail', 'required', 'string', Rule::enum(AttendanceStatus::class)],
            'records.*.note' => ['bail', 'nullable', 'string', 'max:500'],
        ];
    }
}
