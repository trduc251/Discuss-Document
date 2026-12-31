<?php

return [
    'realtime' => [
        // polling | reverb
        'driver' => env('DISCUSS_REALTIME_DRIVER', 'polling'),
    ],
    'poll' => [
        'min_ms' => (int) env('DISCUSS_POLL_MIN_MS', 2000),
        'max_ms' => (int) env('DISCUSS_POLL_MAX_MS', 15000),
    ],
    'typing' => [
        'ttl_seconds' => 6,
    ],
    'upload' => [
        'max_kb' => (int) env('DISCUSS_UPLOAD_MAX_KB', 10240),
        'max_files' => (int) env('DISCUSS_UPLOAD_MAX_FILES', 5),
        'extensions' => ['pdf', 'txt', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'csv', 'docx', 'xlsx', 'zip'],
        'mimes' => [
            'application/pdf',
            'text/plain',
            'text/csv',
            'application/csv',
            'image/png',
            'image/jpeg',
            'image/webp',
            'image/gif',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
        ],
        'inline_mimes' => [
            'image/png',
            'image/jpeg',
            'image/webp',
            'image/gif',
            'application/pdf',
        ],
        'avatar_max_kb' => 2048,
        'avatar_extensions' => ['png', 'jpg', 'jpeg', 'webp'],
        'avatar_mimes' => ['image/png', 'image/jpeg', 'image/webp'],
    ],
    'message' => [
        'max_length' => 6000,
        'edit_window_minutes' => env('DISCUSS_EDIT_WINDOW_MINUTES') !== null && env('DISCUSS_EDIT_WINDOW_MINUTES') !== ''
            ? (int) env('DISCUSS_EDIT_WINDOW_MINUTES')
            : null,
        'require_retract_reason' => true,
        'require_edit_reason' => false,
    ],
    'rate_limits' => [
        'send_per_minute' => (int) env('DISCUSS_RATE_SEND_PER_MINUTE', 60),
        'upload_per_minute' => (int) env('DISCUSS_RATE_UPLOAD_PER_MINUTE', 20),
        'search_per_minute' => (int) env('DISCUSS_RATE_SEARCH_PER_MINUTE', 60),
    ],
    'notifications' => [
        'fanout_sync_threshold' => 25,
    ],
    'ai' => [
        // baseline (ThreadAnalyzer LexRank rules) | model (offline Python AI/Discuss/infer.py)
        'engine' => env('DISCUSS_AI_ENGINE', 'baseline'),
        'python_binary' => env('DISCUSS_AI_PYTHON', 'python'),
        'script_path' => env('DISCUSS_AI_SCRIPT', base_path('AI/Discuss/infer.py')),
        'timeout_seconds' => (int) env('DISCUSS_AI_TIMEOUT_SECONDS', 30),
    ],
];
