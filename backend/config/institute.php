<?php

declare(strict_types=1);

return [
    /*
    | How long a state-changing request waits for a row or table lock held by another transaction before it fails
    | with 409 concurrent_update. Accepts PostgreSQL durations such as 500ms, 5s or 1min.
    */
    'lock_timeout' => env('INSTITUTE_LOCK_TIMEOUT', '5s'),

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
            'extensions' => ['pdf', 'docx', 'pptx', 'xlsx', 'zip', 'jpg', 'png', 'txt'],
        ],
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
