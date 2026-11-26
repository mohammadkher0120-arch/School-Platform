<?php

declare(strict_types=1);

namespace App\Http\Requests;

class ResetPasswordRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc'],
            'token' => ['bail', 'required', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:4096', 'not_regex:/\x00/'],
        ];
    }
}
