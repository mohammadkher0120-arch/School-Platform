<?php

namespace App\Http\Requests;

use App\Models\Role;

class StoreRoleRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'regex:/\A[a-z][a-z0-9_]{1,49}\z/', 'not_in:'.Role::ADMINISTRATOR, 'unique:roles,name'],
            'display_name_ar' => ['bail', 'required', 'string', 'max:100', 'regex:/\S/u'],
            'display_name_en' => ['bail', 'nullable', 'string', 'max:100'],
            'description' => ['bail', 'nullable', 'string', 'max:1000'],
            'permissions' => ['bail', 'present', 'array', 'list'],
            'permissions.*' => ['bail', 'required', 'string', 'distinct:strict', 'exists:permissions,name'],
        ];
    }
}
