<?php

return [
    'enabled' => env('PLAN_AI_ASSISTED_PROJECT_ENABLED', false),
    'member_enabled' => env('PLAN_AI_ASSISTED_PROJECT_MEMBER_ENABLED', true),
    'admin_enabled' => env('PLAN_AI_ASSISTED_PROJECT_ADMIN_ENABLED', true),
    'ocr_enabled' => env('PLAN_AI_ASSISTED_PROJECT_OCR_ENABLED', true),
    'ocr_model' => env('PLAN_AI_ASSISTED_PROJECT_OCR_MODEL'),
    'endpoint' => env('PLAN_AI_ASSISTED_PROJECT_ENDPOINT'),
    'api_key' => env('PLAN_AI_ASSISTED_PROJECT_API_KEY'),
    'model' => env('PLAN_AI_ASSISTED_PROJECT_MODEL'),
    'timeout' => (int) env('PLAN_AI_ASSISTED_PROJECT_TIMEOUT', 30),
    'cache_seconds' => (int) env('PLAN_AI_ASSISTED_PROJECT_CACHE_SECONDS', 900),
    'max_input_bytes' => (int) env('PLAN_AI_ASSISTED_PROJECT_MAX_INPUT_BYTES', 8000),
    'max_output_tokens' => (int) env('PLAN_AI_ASSISTED_PROJECT_MAX_OUTPUT_TOKENS', 512),
    'daily_requests' => (int) env('PLAN_AI_ASSISTED_PROJECT_DAILY_REQUESTS', 100),
    'daily_tokens' => (int) env('PLAN_AI_ASSISTED_PROJECT_DAILY_TOKENS', 50000),
];
