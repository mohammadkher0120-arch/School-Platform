<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * A request that is well formed but breaks a business rule. It renders as {"message", "error_code"} with its own
 * HTTP status and is never reported, because it describes the client's request rather than a failure of the system.
 */
abstract class ApiException extends RuntimeException
{
    /** The message used when the thrower does not supply a more specific one. */
    public const MESSAGE = 'The request conflicts with the current state of the data.';

    /**
     * @param  array<string, scalar|null>  $context  identifiers that help support find the record (never personal data)
     */
    public function __construct(private readonly array $context = [], ?string $message = null, ?Throwable $previous = null)
    {
        parent::__construct($message ?? static::MESSAGE, 0, $previous);
    }

    /** The stable, machine-readable code clients branch on. */
    abstract public function errorCode(): string;

    abstract public function status(): int;

    /**
     * @return array<string, scalar|null>
     */
    public function context(): array
    {
        return $this->context;
    }

    public function render(): JsonResponse
    {
        return response()->json(
            ['message' => $this->getMessage(), 'error_code' => $this->errorCode()],
            $this->status(),
            ['Cache-Control' => 'no-store, private'],
        );
    }
}
