<?php

return [
    'display_timezone' => env('FMS_DISPLAY_TIMEZONE', 'Asia/Bangkok'),

    'evidence' => [
        'max_size_kilobytes' => 5_120,
        'max_steps' => 200_000,
        'providers' => [
            'apple_health' => 'Apple Health',
            'google_fit' => 'Google Fit',
            'samsung_health' => 'Samsung Health',
            'garmin' => 'Garmin Connect',
            'fitbit' => 'Fitbit',
            'other' => 'อุปกรณ์หรือแอปอื่น',
        ],
    ],

    'walking' => [
        'max_session_seconds' => 86_400,
        'max_steps' => 200_000,
        'max_offline_days' => 30,
        'stride_meters' => 0.75,
        'calories_per_step' => 0.04,
        'detector' => [
            'algorithm_version' => '1.0.0',
            'threshold' => 1.1,
            'reset_threshold' => 0.35,
            'minimum_step_interval_ms' => 280,
            'gravity_alpha' => 0.9,
            'smoothing_alpha' => 0.45,
        ],
    ],

    'bootstrap_super_admin' => [
        'name' => env('FMS_SUPER_ADMIN_NAME', 'ผู้ดูแลระบบสูงสุด'),
        'email' => env('FMS_SUPER_ADMIN_EMAIL', ''),
        'password' => env('FMS_SUPER_ADMIN_PASSWORD', ''),
    ],
];
