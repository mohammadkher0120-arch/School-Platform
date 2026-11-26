<?php

declare(strict_types=1);

namespace App\Http\Requests\Finance;

use App\Http\Requests\Money;
use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

/**
 * Either enrollment_id (billed at the agreed price unless lines are given) or student_id with lines.
 */
final class StoreInvoiceRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'enrollment_id' => ['bail', 'nullable', 'required_without:student_id', 'prohibits:student_id', 'integer', 'min:1', Rule::exists('enrollments', 'id')],
            'student_id' => ['bail', 'nullable', 'required_without:enrollment_id', 'integer', 'min:1', Rule::exists('students', 'id')],
            'lines' => ['bail', 'nullable', 'required_with:student_id', 'array', 'list', 'min:1', 'max:50'],
            'lines.*' => ['bail', 'required', 'array:description,amount'],
            'lines.*.description' => ['bail', 'required', 'string', 'max:255'],
            'lines.*.amount' => Money::rule(positive: false),
            'due_date' => ['bail', 'nullable', 'date_format:Y-m-d'],
            'notes' => ['bail', 'nullable', 'string', 'max:2000'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['notes'];
    }
}
