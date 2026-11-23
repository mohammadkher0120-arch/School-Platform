<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A request that is valid in shape but conflicts with the current state of the school data.
 * It always renders as HTTP 409 with the message, which is written for API clients.
 */
final class DomainConflict extends RuntimeException {}
