<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A bulk save tried to overwrite a recorded attendance status or mark.
 */
final class CorrectionRequiredException extends ApiException
{
    public const MESSAGE = 'A recorded value can only change through a correction with a reason.';

    public function errorCode(): string
    {
        return 'correction_required';
    }

    public function status(): int
    {
        return 409;
    }
}
