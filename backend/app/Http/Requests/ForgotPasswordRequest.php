<?php

declare(strict_types=1);

namespace App\Http\Requests;

class ForgotPasswordRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return ['email' => ['bail', 'required', 'string', 'max:254', 'email:rfc']];
    }
}
