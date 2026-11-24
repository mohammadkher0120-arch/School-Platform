<?php

namespace App\Http\Requests;

class StoreFeeStructureRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'grade_level_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'fee_category_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'amount' => Money::rule(positive: false),
            'is_mandatory' => ['bail', 'boolean:strict'],
        ];
    }
}
