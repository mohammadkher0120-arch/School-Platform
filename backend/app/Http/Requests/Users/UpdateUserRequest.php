<?php

declare(strict_types=1);

namespace App\Http\Requests\Users;

final class UpdateUserRequest extends StoreUserRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $each = $rules['roles.*'];
        unset($rules['roles.*']);

        return array_map(static fn (array $rules): array => ['sometimes', ...$rules], $rules) + ['roles.*' => $each];
    }
}
