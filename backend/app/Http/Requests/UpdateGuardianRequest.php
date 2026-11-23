<?php

namespace App\Http\Requests;

class UpdateGuardianRequest extends StoreGuardianRequest
{
    public function rules(): array
    {
        return array_map(static fn (array $rules): array => ['sometimes', ...$rules], [
            ...parent::rules(),
            'is_active' => ['bail', 'required', 'boolean:strict'],
        ]);
    }
}
