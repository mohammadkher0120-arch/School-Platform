<?php

declare(strict_types=1);

namespace App\Http\Requests\Finance;

use App\Http\Requests\Money;
use Illuminate\Validation\Rule;

final class AllocationRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'allocations' => ['bail', 'nullable', 'prohibited_if:auto_allocate,true', 'array', 'list', 'min:1', 'max:50'],
            'allocations.*' => ['bail', 'required', 'array:invoice_id,amount'],
            'allocations.*.invoice_id' => ['bail', 'required', 'integer', 'min:1', 'distinct', Rule::exists('invoices', 'id')],
            'allocations.*.amount' => Money::rule(),
            'auto_allocate' => ['bail', 'sometimes', 'boolean'],
        ];
    }
}
