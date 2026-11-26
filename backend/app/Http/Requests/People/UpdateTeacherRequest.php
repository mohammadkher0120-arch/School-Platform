<?php

declare(strict_types=1);

namespace App\Http\Requests\People;

use App\Http\Requests\StrictJsonRequest;

final class UpdateTeacherRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'bail', 'required', 'string', 'max:200'],
            'phone' => ['sometimes', 'bail', 'nullable', 'string', 'max:30', 'regex:/\A[0-9+() -]+\z/'],
            'specialization' => ['sometimes', 'bail', 'nullable', 'string', 'max:150'],
            'is_active' => ['sometimes', 'bail', 'required', 'boolean'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['full_name', 'phone', 'specialization'];
    }
}
