<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The meeting days of a group, stored as three-letter keys in groups.schedule_days.
 */
enum Weekday: string
{
    case Sunday = 'sun';
    case Monday = 'mon';
    case Tuesday = 'tue';
    case Wednesday = 'wed';
    case Thursday = 'thu';
    case Friday = 'fri';
    case Saturday = 'sat';

    /**
     * The weekday of a date, where Carbon's dayOfWeek counts from Sunday = 0.
     */
    public static function fromDayOfWeek(int $dayOfWeek): self
    {
        return self::cases()[$dayOfWeek];
    }
}
