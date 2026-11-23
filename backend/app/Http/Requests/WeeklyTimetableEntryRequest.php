<?php

namespace App\Http\Requests;

class WeeklyTimetableEntryRequest extends SchoolTimetableRequest
{
    public function rules(): array
    {
        $presence = $this->isMethod('PATCH') ? ['sometimes', 'bail', 'required'] : ['bail', 'required'];
        $identifier = [...$presence, 'integer:strict', 'min:1'];

        return [
            'weekday' => [...$presence, 'integer:strict', 'between:1,7'],
            'school_period_id' => $identifier,
            'teacher_class_assignment_id' => $identifier,
            'room_id' => ['sometimes', 'bail', 'nullable', 'integer:strict', 'min:1'],
        ];
    }
}
