<?php

return [
    'label' => 'Tài liệu',
    'icon' => '📄',
    'color' => '#087468',
    'enabled' => true,
    'sort_order' => 100,
    'group' => 'Hành chính',
    'route' => '/modules/documents',
    'documents' => [
        'max_upload_kb' => 10240,
        'preview_char_limit' => 16000,
        'ai_python_binary' => env('DOCUMENTS_AI_PYTHON', 'python'),
        'ai_script_path' => env('DOCUMENTS_AI_SCRIPT', base_path('AI/Documents/infer.py')),
        'ai_timeout_seconds' => 30,
        'allowed_extensions' => ['pdf', 'txt', 'md', 'csv', 'json', 'docx', 'png', 'jpg', 'jpeg'],
        'user_quota_bytes' => (int) env('DOCUMENTS_USER_QUOTA_BYTES', 104857600),
        'quota_warn_percent' => (int) env('DOCUMENTS_QUOTA_WARN_PERCENT', 80),
        'ocr_binary' => env('DOCUMENTS_OCR_BINARY', ''),
        'rate_limits' => [
            'upload_per_minute' => (int) env('DOCUMENTS_RATE_UPLOAD_PER_MINUTE', 30),
            'download_per_minute' => (int) env('DOCUMENTS_RATE_DOWNLOAD_PER_MINUTE', 60),
            'ai_per_minute' => (int) env('DOCUMENTS_RATE_AI_PER_MINUTE', 15),
            'share_per_minute' => (int) env('DOCUMENTS_RATE_SHARE_PER_MINUTE', 30),
            'mutate_per_minute' => (int) env('DOCUMENTS_RATE_MUTATE_PER_MINUTE', 60),
        ],
    ],
];
