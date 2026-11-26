<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Brick\Math\BigDecimal;
use Closure;

/**
 * Validation of money sent as a decimal string with at most two decimals, so that JSON clients never lose precision.
 */
final class Money
{
    public const PATTERN = '/\\A(?:0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,2})?\\z/';

    /**
     * @return list<mixed>
     */
    public static function rule(bool $positive = true, bool $nullable = false): array
    {
        return [
            'bail', ...($nullable ? ['nullable'] : ['required']), 'string', 'regex:'.self::PATTERN,
            static function (string $attribute, mixed $value, Closure $fail) use ($positive): void {
                if ($positive && is_string($value) && BigDecimal::of($value)->isLessThanOrEqualTo(0)) {
                    $fail('The :attribute must be greater than zero.');
                }
            },
        ];
    }
}
