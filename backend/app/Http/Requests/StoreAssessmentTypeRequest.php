<?php

namespace App\Http\Requests;

class StoreAssessmentTypeRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:100'],
            'name_en' => ['bail', 'nullable', 'string', 'max:100'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['code', 'name_ar', 'name_en'];
    }
}
