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
    ],
];
