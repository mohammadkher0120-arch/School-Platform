<?php

namespace App\Http\Requests;

class UpdateTeacherRequest extends StoreTeacherRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['employee_number']);
        $rules['is_active'] = ['bail', 'boolean:strict'];

        return array_map(static fn (array $rules): array => ['sometimes', ...$rules], $rules);
    }
}
