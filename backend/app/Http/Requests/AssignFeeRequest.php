<?php

namespace App\Http\Requests;

class AssignFeeRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'fee_structure_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'amount_override' => Money::rule(positive: false, nullable: true),
        ];
    }
}
