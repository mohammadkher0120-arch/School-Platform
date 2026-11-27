<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The institute's calendar day. Timestamps stay in UTC, but "today" (a default payment date, the groups meeting
 * today, what is overdue) is the day on the institute's clock: for an institute east of UTC, the UTC date lags behind
 * for the first hours after local midnight.
 */
final class InstituteClock
{
    public static function timezone(): string
    {
        return (string) config('institute.timezone', 'UTC');
    }

    /** Midnight of the institute's current day, in the institute's zone. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone())->startOfDay();
    }
}
