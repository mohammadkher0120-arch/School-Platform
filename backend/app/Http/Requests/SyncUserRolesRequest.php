<?php

namespace App\Http\Requests;

class SyncUserRolesRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'roles' => ['bail', 'present', 'array', 'list'],
            'roles.*' => ['bail', 'required', 'string', 'distinct:strict', 'exists:roles,name'],
        ];
    }
}
