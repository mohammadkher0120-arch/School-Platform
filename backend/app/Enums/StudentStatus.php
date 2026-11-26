<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The administrative state of a student record.
 */
enum StudentStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';
}
