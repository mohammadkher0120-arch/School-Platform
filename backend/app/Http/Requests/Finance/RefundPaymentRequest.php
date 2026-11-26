<?php

declare(strict_types=1);

namespace App\Http\Requests\Finance;

use App\Http\Requests\Money;
use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

final class RefundPaymentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'amount' => Money::rule(),
            'reason' => ['bail', 'required', 'string', 'min:3', 'max:500'],
            'invoice_id' => ['bail', 'nullable', 'integer', 'min:1', Rule::exists('invoices', 'id')],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['reason'];
    }
}
