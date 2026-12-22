<?php
// SpreeMart configuration. Values can be overridden with environment variables.

return [
    'app_name' => 'SpreeMart',

    'db' => [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => getenv('DB_PORT') ?: '3306',
        'name'     => getenv('DB_NAME') ?: 'spreemart',
        'user'     => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASSWORD') ?: '',
    ],

    // Delivery pricing, in US cents
    'delivery' => [
        'door'           => 499,   // $4.99
        'pickup'         => 299,   // $2.99
        'free_threshold' => 5000,  // door delivery is free from $50.00
    ],

    'upload_max_bytes' => 2 * 1024 * 1024,

    // Card payments through Paystack (https://dashboard.paystack.com > Settings > API Keys).
    // Set PAYSTACK_SECRET_KEY on the server; card checkout stays hidden until it is set.
    // Use your sk_test_ key while testing. Charging in USD must be enabled on your Paystack account.
    'paystack' => [
        'secret_key' => getenv('PAYSTACK_SECRET_KEY') ?: '',
        'currency'   => getenv('PAYSTACK_CURRENCY') ?: 'USD',
    ],
];
