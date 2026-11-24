<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreDiscountRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:100'],
            'name_en' => ['bail', 'nullable', 'string', 'max:100'],
            'kind' => ['bail', 'required', 'string', Rule::in(['percentage', 'fixed'])],
            'value' => Money::rule(),
            'is_scholarship' => ['bail', 'boolean:strict'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['code', 'name_ar', 'name_en'];
    }
}
