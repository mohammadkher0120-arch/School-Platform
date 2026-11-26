<?php

declare(strict_types=1);

namespace App\Services\Finance;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Exact two-decimal arithmetic for amounts, which travel as strings and never pass through floats.
 */
final class Money
{
    public static function of(string|int|float|null $amount): BigDecimal
    {
        return BigDecimal::of((string) ($amount ?? '0'))->toScale(2, RoundingMode::HalfUp);
    }

    public static function format(BigDecimal $amount): string
    {
        return (string) $amount->toScale(2, RoundingMode::HalfUp);
    }
}
