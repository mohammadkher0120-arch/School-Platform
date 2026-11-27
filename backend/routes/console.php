<?php

declare(strict_types=1);

// Console commands live in app/Console/Commands and are registered in bootstrap/app.php.
// Scheduled tasks are declared here with Illuminate\Support\Facades\Schedule.

use Illuminate\Support\Facades\Schedule;

Schedule::command('exams:finalize-expired')->everyMinute()->withoutOverlapping();
