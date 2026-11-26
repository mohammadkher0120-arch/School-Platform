<?php

declare(strict_types=1);

namespace App\Http\Requests\People;

use App\Http\Requests\StrictJsonRequest;

final class StoreTeacherRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'full_name' => ['bail', 'required', 'string', 'max:200'],
            'phone' => ['bail', 'nullable', 'string', 'max:30', 'regex:/\A[0-9+() -]+\z/'],
            'specialization' => ['bail', 'nullable', 'string', 'max:150'],
            'account' => ['bail', 'nullable', 'array:email,password'],
            'account.email' => ['bail', 'required_with:account', 'string', 'max:254', 'email:rfc'],
            'account.password' => ['bail', 'required_with:account', 'string', 'min:12', 'max:72', 'not_regex:/\x00/'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['full_name', 'phone', 'specialization'];
    }
}
