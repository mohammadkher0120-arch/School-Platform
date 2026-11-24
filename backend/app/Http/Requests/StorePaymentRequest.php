<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePaymentRequest extends StrictJsonRequest
{
    public const METHODS = ['cash', 'bank_transfer', 'cheque', 'card', 'other'];

    public function rules(): array
    {
        return [
            'student_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'amount' => Money::rule(),
            'method' => ['bail', 'required', 'string', Rule::in(self::METHODS)],
            'reference' => ['bail', 'nullable', 'string', 'max:100'],
            'payer_name' => ['bail', 'nullable', 'string', 'max:255'],
            'notes' => ['bail', 'nullable', 'string', 'max:500'],
            'paid_on' => ['bail', 'nullable', 'string', 'regex:/\\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\\z/', 'date_format:Y-m-d', 'before_or_equal:today'],
            'allocate' => ['bail', 'string', Rule::in(['auto', 'none'])],
            'allocations' => ['bail', 'array', 'list', 'max:50'],
            ...AllocationRules::rules('allocations.*'),
        ];
    }

    protected function trimmedFields(): array
    {
        return ['reference', 'payer_name', 'notes'];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $data = $validator->getData();
            if ($validator->errors()->isEmpty() && isset($data['allocate'], $data['allocations'])) {
                $validator->errors()->add('allocations', 'Send either allocate or allocations, not both.');
            }
        }];
    }
}
