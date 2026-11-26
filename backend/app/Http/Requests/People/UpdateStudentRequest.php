<?php

declare(strict_types=1);

namespace App\Http\Requests\People;

use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

final class UpdateStudentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'student_number' => ['sometimes', 'bail', 'required', 'string', 'max:30', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
            'full_name' => ['sometimes', 'bail', 'required', 'string', 'max:200'],
            'phone' => ['sometimes', 'bail', 'nullable', 'string', 'max:30', 'regex:/\A[0-9+() -]+\z/'],
            'guardian_name' => ['sometimes', 'bail', 'nullable', 'string', 'max:200'],
            'guardian_phone' => ['sometimes', 'bail', 'nullable', 'string', 'max:30', 'regex:/\A[0-9+() -]+\z/'],
            // Archiving has its own endpoint, which checks the student's enrollments first.
            'status' => ['sometimes', 'bail', 'required', 'string', Rule::in(['active', 'inactive'])],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['student_number', 'full_name', 'phone', 'guardian_name', 'guardian_phone'];
    }
}
