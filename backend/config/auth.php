<?php

return [
    'defaults' => [
        'guard' => 'staff',
        'passwords' => 'staff_users',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'staff_users',
        ],
        // Bearer tokens (Sanctum). Each guard only accepts tokens of its own model.
        'staff' => [
            'driver' => 'sanctum',
            'provider' => 'staff_users',
        ],
        'buyer' => [
            'driver' => 'sanctum',
            'provider' => 'buyers',
        ],
    ],

    'providers' => [
        'staff_users' => [
            'driver' => 'eloquent',
            'model' => App\Models\StaffUser::class,
        ],
        'buyers' => [
            'driver' => 'eloquent',
            'model' => App\Models\Buyer::class,
        ],
    ],

    'passwords' => [
        'staff_users' => [
            'provider' => 'staff_users',
            'table' => 'password_resets',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => 10800,
];
