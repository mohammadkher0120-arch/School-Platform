<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;

/**
 * Controllers stay thin: the route authorizes through a policy, the form request validates, a service executes and
 * the controller shapes the response.
 */
abstract class Controller
{
    use RespondsWithJson;
}
