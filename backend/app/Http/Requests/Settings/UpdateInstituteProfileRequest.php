<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Http\Requests\StrictJsonRequest;

final class UpdateInstituteProfileRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:200'],
            'phone' => ['bail', 'present', 'nullable', 'string', 'max:30', 'regex:/\A[0-9+() -]+\z/'],
            'email' => ['bail', 'present', 'nullable', 'string', 'max:254', 'email:rfc'],
            'address' => ['bail', 'present', 'nullable', 'string', 'max:500'],
            'currency_code' => ['bail', 'required', 'string', 'regex:/\A[A-Z]{3}\z/'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['name', 'phone', 'email', 'address'];
    }
}
