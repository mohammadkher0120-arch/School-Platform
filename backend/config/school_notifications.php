<?php

return [
    /*
     * Channels used besides the in-app (database) notification. A channel also needs an address on the recipient.
     * SMS is off until a gateway is configured. The "log" driver writes a masked record to the log for local work.
     */
    'channels' => [
        'mail' => (bool) env('SCHOOL_NOTIFY_MAIL', true),
        'sms' => (bool) env('SCHOOL_NOTIFY_SMS', false),
    ],

    'sms_driver' => env('SMS_DRIVER', 'log'),

    // A guardian is reminded about an overdue invoice at most once in this many days.
    'overdue_reminder_every_days' => (int) env('OVERDUE_REMINDER_DAYS', 7),
];
