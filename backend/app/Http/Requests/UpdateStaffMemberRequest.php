<?php

namespace App\Http\Requests;

class UpdateStaffMemberRequest extends StoreStaffMemberRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['employee_number']);
        $rules['is_active'] = ['bail', 'boolean:strict'];

        return array_map(static fn (array $rule): array => ['sometimes', ...$rule], $rules);
    }
}
