<?php

namespace App\Http\Requests;

class UpdateGradingScaleRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'name_ar' => ['bail', 'sometimes', 'required', 'string', 'max:100'],
            'name_en' => ['bail', 'sometimes', 'nullable', 'string', 'max:100'],
            'pass_percentage' => ['bail', 'sometimes', 'string', 'regex:'.StoreGradingScaleRequest::PERCENT],
            'is_default' => ['bail', 'sometimes', 'boolean:strict'],
            'is_active' => ['bail', 'sometimes', 'boolean:strict'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['name_ar', 'name_en'];
    }
}
