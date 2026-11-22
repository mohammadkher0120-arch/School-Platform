<?php

namespace App\Http\Requests;

class UpdateClassSectionRequest extends StoreClassSectionRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['grade_level_id'], $rules['section_code']);

        return [
            ...array_map(fn (array $rules): array => ['sometimes', ...$rules], $rules),
            'is_active' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }
}
