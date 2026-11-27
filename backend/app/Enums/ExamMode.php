<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * An offline exam is held in class and its marks are recorded afterwards; an online exam is taken in the application.
 */
enum ExamMode: string
{
    case Offline = 'offline';
    case Online = 'online';
}
