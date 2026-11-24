<?php

namespace App\Http\Requests;

class UpdateFeeStructureRequest extends StoreFeeStructureRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['grade_level_id'], $rules['fee_category_id']);
        $rules['is_active'] = ['bail', 'boolean:strict'];

        return array_map(static fn (array $rule): array => ['sometimes', ...array_values(array_filter($rule, static fn ($item): bool => $item !== 'required'))], $rules);
    }
}
