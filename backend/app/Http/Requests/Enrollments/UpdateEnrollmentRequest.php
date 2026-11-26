<?php

declare(strict_types=1);

namespace App\Http\Requests\Enrollments;

use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

final class UpdateEnrollmentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'bail', 'required', 'string', Rule::in(['withdrawn', 'completed'])],
            'withdrawn_at' => ['bail', 'nullable', 'date_format:Y-m-d', 'prohibited_unless:status,withdrawn'],
            'notes' => ['sometimes', 'bail', 'nullable', 'string', 'max:2000'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['notes'];
    }
}
