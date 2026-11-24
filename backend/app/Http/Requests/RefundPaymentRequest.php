<?php

namespace App\Http\Requests;

class RefundPaymentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'invoice_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'amount' => Money::rule(),
            'reason' => ['bail', 'required', 'string', 'min:3', 'max:500'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['reason'];
    }
}
