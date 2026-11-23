<?php

namespace App\Http\Requests;

class StoreDepartmentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:150'],
            'name_en' => ['bail', 'nullable', 'string', 'max:150'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['code', 'name_ar', 'name_en'];
    }
}
