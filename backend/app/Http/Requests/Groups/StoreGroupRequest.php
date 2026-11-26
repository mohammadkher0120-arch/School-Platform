<?php

declare(strict_types=1);

namespace App\Http\Requests\Groups;

use App\Enums\GroupStatus;
use App\Enums\Weekday;
use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

class StoreGroupRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'course_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('courses', 'id')],
            'teacher_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
            'name' => ['bail', 'required', 'string', 'max:150'],
            'capacity' => ['bail', 'required', 'integer', 'min:1', 'max:1000'],
            'start_date' => ['bail', 'required', 'date_format:Y-m-d'],
            'end_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'schedule_days' => ['bail', 'required', 'array', 'list', 'min:1', 'max:7'],
            'schedule_days.*' => ['bail', 'required', 'string', 'distinct', Rule::enum(Weekday::class)],
            'start_time' => ['bail', 'required', 'date_format:H:i'],
            'end_time' => ['bail', 'required', 'date_format:H:i', 'after:start_time'],
            'room_name' => ['bail', 'nullable', 'string', 'max:100'],
            'status' => ['bail', 'sometimes', 'string', Rule::enum(GroupStatus::class)],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['name', 'room_name'];
    }
}
