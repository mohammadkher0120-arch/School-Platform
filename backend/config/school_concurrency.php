<?php

return [
    /*
     * How long a state-changing request waits for a lock held by another transaction before it answers 409.
     * A PostgreSQL duration: a number followed by ms, s or min. Empty leaves the database's own setting.
     */
    'lock_timeout' => env('SCHOOL_LOCK_TIMEOUT', '5s'),
];
