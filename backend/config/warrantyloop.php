<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:4200'),

    'otp' => [
        // Never effective outside APP_ENV=local (see BuyerOtpService::devEchoEnabled).
        'dev_echo' => (bool) env('OTP_DEV_ECHO', false),
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 10),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'resend_seconds' => (int) env('OTP_RESEND_SECONDS', 60),
        'max_sends_per_email_hour' => (int) env('OTP_MAX_SENDS_PER_EMAIL_HOUR', 5),
        'max_sends_per_ip_hour' => (int) env('OTP_MAX_SENDS_PER_IP_HOUR', 20),
    ],

    'public_rate_per_minute' => (int) env('PUBLIC_RATE_PER_MINUTE', 60),

    'photos' => [
        'max_kb' => (int) env('PHOTO_MAX_KB', 10240),
        'max_side' => (int) env('PHOTO_MAX_SIDE', 2000),
        'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'],
    ],

    'claims' => [
        'max_photos' => (int) env('CLAIM_MAX_PHOTOS', 6),
        'min_description' => (int) env('CLAIM_MIN_DESCRIPTION', 20),
    ],

    'recalls' => [
        'mail_batch_size' => (int) env('RECALL_MAIL_BATCH_SIZE', 100),
    ],

    // Defaults for new brands (each brand can override them in its settings).
    'brand_defaults' => [
        'primary_color' => '#C2410C',
        'alert_settings' => ['expiry_days' => [60, 30, 7]],
        'registration_window_days' => 365,
        'auto_approve' => true,
        'require_receipt' => true,
        'points_per_registration' => 100,
        'points_expiry_months' => 12,
        'warranty_months' => 12,
    ],

    'pagination' => [
        'default' => 20,
        'max' => 100,
    ],
];
