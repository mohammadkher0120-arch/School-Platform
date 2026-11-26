<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';

use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Tests\Support\DatabaseSafetyGuard;

// Load what the suite-wide database check needs without installing global handlers.
$app = require __DIR__.'/../bootstrap/app.php';
$app->bootstrapWith([
    LoadEnvironmentVariables::class,
    LoadConfiguration::class,
]);
$app->register(DatabaseServiceProvider::class);

// Enforce fail-closed testing database safety before any test suite executes
DatabaseSafetyGuard::check($app);
