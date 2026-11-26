<?php

declare(strict_types=1);

namespace App\Http\Requests;

class ChangePasswordRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['bail', 'required', 'string', 'max:4096'],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:4096', 'not_regex:/\x00/', 'different:current_password'],
        ];
    }
}
