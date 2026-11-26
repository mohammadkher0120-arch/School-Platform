<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use ReflectionFunction;
use Tests\Support\DatabaseSafetyGuard;

abstract class TestCase extends BaseTestCase
{
    /**
     * Creates the application and enforces database safety guard before test lifecycle.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        DatabaseSafetyGuard::check($app, force: true);

        return $app;
    }

    protected function flushState(): void
    {
        // Remove Laravel's own handlers before its global flush can drain PHPUnit's stack.
        if ($this->isLaravelBootstrapHandler(get_error_handler())) {
            restore_error_handler();
        }

        if ($this->isLaravelBootstrapHandler(get_exception_handler())) {
            restore_exception_handler();
        }

        HandleExceptions::forgetApp();
        HandleExceptions::$reservedMemory = null;

        parent::flushState();
    }

    private function isLaravelBootstrapHandler(?callable $handler): bool
    {
        return $handler instanceof Closure
            && (new ReflectionFunction($handler))->getClosureThis() instanceof HandleExceptions;
    }
}
