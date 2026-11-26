<?php

declare(strict_types=1);

namespace App\Http\Requests\Finance;

use App\Enums\PaymentMethod;
use App\Http\Requests\Money;
use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

final class StorePaymentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'student_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('students', 'id')],
            'amount' => Money::rule(),
            'method' => ['bail', 'required', 'string', Rule::enum(PaymentMethod::class)],
            'reference' => ['bail', 'nullable', 'string', 'max:100'],
            'notes' => ['bail', 'nullable', 'string', 'max:500'],
            'paid_on' => ['bail', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            ...AllocationRules::rules(),
        ];
    }

    protected function trimmedFields(): array
    {
        return ['reference', 'notes'];
    }
}
