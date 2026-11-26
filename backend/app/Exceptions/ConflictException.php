<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

/**
 * A state conflict that has no dedicated exception class. The error code still identifies the rule precisely.
 */
final class ConflictException extends ApiException
{
    /**
     * @param  array<string, scalar|null>  $context
     */
    public function __construct(string $message, private readonly string $conflictCode, array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($context, $message, $previous);
    }

    public function errorCode(): string
    {
        return $this->conflictCode;
    }

    public function status(): int
    {
        return 409;
    }
}
