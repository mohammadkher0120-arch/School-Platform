<?php

namespace App\Http\Requests;

class UpdateDiscountRequest extends StoreDiscountRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['code'], $rules['kind']);
        $rules['is_active'] = ['bail', 'boolean:strict'];

        return array_map(static fn (array $rule): array => ['sometimes', ...$rule], $rules);
    }
}
