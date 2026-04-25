<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gemini' => [
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/'),
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-flash-latest,gemini-2.5-flash-lite'),
    ],

    'overpass' => [
        'base_url' => env('OVERPASS_BASE_URL', 'https://overpass-api.de/api/interpreter'),
    ],

    'newsapi' => [
        'base_url' => env('NEWS_API_BASE_URL', 'https://newsapi.org/v2/everything'),
        'api_key' => env('NEWS_API_KEY', ''),
        'query' => env('NEWS_API_QUERY', '(diabetes OR "gula darah" OR insulin OR "diet sehat" OR "kontrol gula darah" OR "indeks glikemik")'),
        'language' => env('NEWS_API_LANGUAGE', 'id'),
        'page_size' => env('NEWS_API_PAGE_SIZE', 25),
        'max_pages' => env('NEWS_API_MAX_PAGES', 2),
        'max_articles' => env('NEWS_API_MAX_ARTICLES', 60),
        'min_articles' => env('NEWS_API_MIN_ARTICLES', 18),
        'cache_seconds' => env('NEWS_API_CACHE_SECONDS', 300),
    ],

    'diabetes_model' => [
        'python_bin' => env('DIABETES_MODEL_PYTHON', 'python'),
        'script_path' => env('DIABETES_MODEL_SCRIPT', base_path('scripts/detect_tflite.py')),
        'model_path' => env('DIABETES_MODEL_PATH', storage_path('app/models/model.tflite')),
        'labels_path' => env('DIABETES_MODEL_LABELS_PATH', storage_path('app/models/labels.txt')),
        'timeout' => env('DIABETES_MODEL_TIMEOUT', 45),
    ],

];
