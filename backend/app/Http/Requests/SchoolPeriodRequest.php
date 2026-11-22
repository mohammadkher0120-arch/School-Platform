<?php

namespace App\Http\Requests;

class SchoolPeriodRequest extends SchoolTimetableRequest
{
    public function rules(): array
    {
        $presence = $this->isMethod('PATCH') ? ['sometimes', 'bail', 'required'] : ['bail', 'required'];
        $time = [...$presence, 'string', 'regex:/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/'];

        return [
            'period_number' => [...$presence, 'integer:strict', 'between:1,32767'],
            'start_time' => $time,
            'end_time' => $time,
        ];
    }
}
