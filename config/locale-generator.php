<?php

return [
    'source_locale' => env('APP_LOCALE', 'en'), // Default Language
    'views_path' => env('LOCALE_GENERATOR_VIEWS_PATH', resource_path('views')),
    'google_translate' => [
        'api_key' => env('GOOGLE_TRANSLATE_API_KEY'), // For Google Translate V2 (Basic REST API)
        // WARNING: Ensure you do NOT commit your google-credentials.json file to version control.
        // It is strongly recommended to add it to your project's .gitignore file.
        'key_file' => env('GOOGLE_TRANSLATE_KEY_FILE', storage_path('app/google-credentials.json')), // For V3
        'project_id' => env('GOOGLE_PROJECT_ID'), // For V3
    ],
    'deepl_api_key' => env('DEEPL_API_KEY'),
    'api_limit' => [
        'chunk_size' => env('LOCALE_GENERATOR_CHUNK_SIZE', 20),
        'sleep_duration' => env('LOCALE_GENERATOR_SLEEP_DURATION', 1), // Sleep duration between chunks in seconds
    ],
];
