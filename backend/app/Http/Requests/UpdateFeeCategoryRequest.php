<?php

namespace App\Http\Requests;

class UpdateFeeCategoryRequest extends StoreFeeCategoryRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['code']);
        $rules['is_active'] = ['bail', 'boolean:strict'];

        return array_map(static fn (array $rule): array => ['sometimes', ...$rule], $rules);
    }
}
