<?php

declare(strict_types=1);

return [
    /*
    | How long a state-changing request waits for a row or table lock held by another transaction before it fails
    | with 409 concurrent_update. Accepts PostgreSQL durations such as 500ms, 5s or 1min.
    */
    'lock_timeout' => env('INSTITUTE_LOCK_TIMEOUT', '5s'),

    /*
    | The institute's clock. Timestamps are stored and returned in UTC; the frontend shows and enters times in this
    | zone (it is part of the institute profile) and the server writes notification texts in it.
    */
    'timezone' => env('INSTITUTE_TIMEZONE', 'Asia/Amman'),

    /*
    | Uploaded files live on the private disk and are only streamed through authorized endpoints.
    | Sizes are in kilobytes.
    */
    'uploads' => [
        'disk' => env('INSTITUTE_PRIVATE_DISK', 'local'),
        'public_disk' => env('INSTITUTE_PUBLIC_DISK', 'public'),
        'materials' => [
            'directory' => 'materials',
            'max_kb' => 51200,
            'extensions' => ['pdf', 'mp4', 'webm', 'pptx', 'docx', 'xlsx', 'zip', 'jpg', 'png'],
        ],
        'homework' => [
            'directory' => 'homework',
            'max_kb' => 15360,
            'extensions' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'mp3', 'm4a'],
        ],
        // Exam papers and the answer sheets students upload during an online exam.
        'exams' => [
            'directory' => 'exams',
        ],
        // The most files one homework, submission, exam or exam attempt may carry.
        'max_files' => 10,
        'logo' => [
            'directory' => 'institute',
            'max_kb' => 2048,
            'extensions' => ['jpg', 'png', 'webp'],
        ],
    ],

    'chat' => [
        'messages_per_minute' => (int) env('INSTITUTE_CHAT_MESSAGES_PER_MINUTE', 30),
        'max_message_length' => 4000,
    ],

    /*
    | DemoInstituteSeeder only runs in these environments. Without a password, it generates and prints one.
    */
    'demo' => [
        'environments' => ['local', 'testing'],
        'password' => env('INSTITUTE_DEMO_PASSWORD'),
    ],
];
