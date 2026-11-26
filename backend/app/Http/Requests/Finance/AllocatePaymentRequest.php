<?php

declare(strict_types=1);

namespace App\Http\Requests\Finance;

use App\Http\Requests\StrictJsonRequest;

/**
 * {"allocations": [...]} to apply to given invoices, or {"auto_allocate": true} for the oldest open ones.
 */
final class AllocatePaymentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        $rules = AllocationRules::rules();
        $rules['allocations'][2] = 'required_unless:auto_allocate,true';

        return $rules;
    }
}
