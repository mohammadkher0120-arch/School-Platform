<?php

namespace App\Http\Requests;

class UpdateSubjectRequest extends StoreSubjectRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['code'], $rules['is_active']);

        return [
            ...array_map(static fn (array $rules): array => ['sometimes', ...$rules], $rules),
            'is_active' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }
}
