<?php

namespace App\Http\Requests;

class AssignDiscountRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'discount_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'fee_category_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'note' => ['bail', 'nullable', 'string', 'max:500'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['note'];
    }
}
