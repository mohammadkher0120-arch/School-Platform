<?php

declare(strict_types=1);

namespace App\Http\Requests\People;

use App\Http\Requests\StrictJsonRequest;

final class StoreStudentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'student_number' => ['bail', 'required', 'string', 'max:30', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
            'full_name' => ['bail', 'required', 'string', 'max:200'],
            'phone' => ['bail', 'nullable', 'string', 'max:30', 'regex:/\A[0-9+() -]+\z/'],
            'guardian_name' => ['bail', 'nullable', 'string', 'max:200'],
            'guardian_phone' => ['bail', 'nullable', 'string', 'max:30', 'regex:/\A[0-9+() -]+\z/'],
            'account' => ['bail', 'nullable', 'array:email,password'],
            'account.email' => ['bail', 'required_with:account', 'string', 'max:254', 'email:rfc'],
            'account.password' => ['bail', 'required_with:account', 'string', 'min:12', 'max:72', 'not_regex:/\x00/'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['student_number', 'full_name', 'phone', 'guardian_name', 'guardian_phone'];
    }
}
