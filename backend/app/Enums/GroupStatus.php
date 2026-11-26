<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The lifecycle of a group. Students can only enroll while it is planned or active.
 */
enum GroupStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function acceptsEnrollments(): bool
    {
        return $this === self::Planned || $this === self::Active;
    }
}
