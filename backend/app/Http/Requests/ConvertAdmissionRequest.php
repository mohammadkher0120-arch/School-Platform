<?php

namespace App\Http\Requests;

class ConvertAdmissionRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'student_number' => ['bail', 'required', 'string', 'max:50'],
            'class_section_id' => ['bail', 'required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
            'enrollment_date' => ['bail', 'required', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['student_number'];
    }
}
