<?php

namespace App\Http\Requests;

class UpdateRoleRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        $rules = (new StoreRoleRequest)->rules();
        unset($rules['name']);

        return array_map(static fn (array $rule): array => ['sometimes', ...$rule], $rules);
    }
}
