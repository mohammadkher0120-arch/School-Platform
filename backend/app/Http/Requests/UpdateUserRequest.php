<?php

namespace App\Http\Requests;

class UpdateUserRequest extends StoreUserRequest
{
    public function rules(): array
    {
        $user = $this->route('user');
        $rules = parent::rules();
        unset($rules['roles'], $rules['roles.*']);
        $rules['email'] = ['bail', 'required', 'string', 'max:254', 'email:rfc', $this->uniqueEmail(
            is_string($user) && ctype_digit($user) ? (int) $user : null,
        )];
        $rules['is_active'] = ['bail', 'required', 'boolean:strict'];

        return array_map(static fn (array $rule): array => ['sometimes', ...$rule], $rules);
    }
}
