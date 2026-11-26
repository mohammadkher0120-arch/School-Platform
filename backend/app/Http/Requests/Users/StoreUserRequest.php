<?php

declare(strict_types=1);

namespace App\Http\Requests\Users;

use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc'],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:72', 'not_regex:/\x00/'],
            'is_active' => ['bail', 'sometimes', 'boolean'],
            'roles' => ['bail', 'required', 'array', 'list', 'min:1', 'max:3'],
            'roles.*' => ['bail', 'required', 'string', 'distinct', Rule::in(array_keys((array) config('institute_rbac.roles')))],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['name', 'email'];
    }
}
