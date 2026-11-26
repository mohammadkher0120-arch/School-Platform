<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;

/**
 * Five failed logins from one address for one email lock that pair for a minute.
 */
final class TooManyLoginAttemptsException extends ApiException
{
    public const MESSAGE = 'Too many login attempts. Try again later.';

    public function __construct(private readonly int $retryAfterSeconds)
    {
        parent::__construct();
    }

    public function errorCode(): string
    {
        return 'too_many_attempts';
    }

    public function status(): int
    {
        return 429;
    }

    public function render(): JsonResponse
    {
        return parent::render()->header('Retry-After', (string) $this->retryAfterSeconds);
    }
}
