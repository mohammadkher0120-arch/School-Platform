<?php

declare(strict_types=1);

namespace App\Http\Requests\Enrollments;

use App\Http\Requests\Money;
use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

final class StoreEnrollmentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'student_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'agreed_price' => Money::rule(positive: false, nullable: true),
            'enrolled_at' => ['bail', 'nullable', 'date_format:Y-m-d'],
            'notes' => ['bail', 'nullable', 'string', 'max:2000'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['notes'];
    }
}
