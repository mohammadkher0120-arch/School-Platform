<?php

namespace Tests\Support;

use RuntimeException;

class DatabaseSafetyException extends RuntimeException
{
    // Thrown when testing database environment identity fails safety validation
}
