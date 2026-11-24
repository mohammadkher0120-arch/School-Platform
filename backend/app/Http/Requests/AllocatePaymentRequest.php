<?php

namespace App\Http\Requests;

class AllocatePaymentRequest extends StrictJsonRequest
{
    protected function allowsEmptyPayload(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['allocations' => ['bail', 'array', 'list', 'min:1', 'max:50'], ...AllocationRules::rules('allocations.*')];
    }
}
