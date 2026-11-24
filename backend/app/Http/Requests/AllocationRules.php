<?php

namespace App\Http\Requests;

final class AllocationRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(string $prefix): array
    {
        return [
            $prefix => ['bail', 'array:invoice_id,amount'],
            $prefix.'.invoice_id' => ['bail', 'required', 'integer:strict', 'min:1', 'distinct:strict'],
            $prefix.'.amount' => Money::rule(),
        ];
    }
}
