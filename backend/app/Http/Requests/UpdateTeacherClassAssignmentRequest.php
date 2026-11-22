<?php

namespace App\Http\Requests;

class UpdateTeacherClassAssignmentRequest extends StoreTeacherClassAssignmentRequest
{
    public function rules(): array
    {
        return [
            'end_date' => parent::rules()['end_date'],
            'is_active' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }
}
