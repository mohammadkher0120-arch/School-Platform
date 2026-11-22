<?php

namespace App\Http\Requests;

class UpdateEducationalStageRequest extends StoreEducationalStageRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['code']);

        return [
            ...array_map(fn (array $rules): array => ['sometimes', ...$rules], $rules),
            'is_active' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }
}
