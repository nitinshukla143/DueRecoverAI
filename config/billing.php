<?php

return [
    'admins' => array_filter(array_map('trim', explode(',', (string) env('SUPER_ADMIN_IDS', '')))),
    'plans' => [
        'free' => ['usd' => 0, 'inr' => 0, 'customers' => 5, 'invoices' => 10, 'ai' => 10],
        'starter' => ['usd' => 9, 'inr' => 799, 'customers' => 50, 'invoices' => 100, 'ai' => 100],
        'professional' => ['usd' => 29, 'inr' => 2499, 'customers' => 250, 'invoices' => 500, 'ai' => 500],
        'business' => ['usd' => 79, 'inr' => 6499, 'customers' => 1000, 'invoices' => 2000, 'ai' => 2000],
    ],
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook' => env('STRIPE_WEBHOOK_SECRET'),
        'prices' => ['starter' => env('STRIPE_STARTER_PRICE'), 'professional' => env('STRIPE_PROFESSIONAL_PRICE'), 'business' => env('STRIPE_BUSINESS_PRICE')],
    ],
    'razorpay' => [
        'key' => env('RAZORPAY_KEY_ID'),
        'secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook' => env('RAZORPAY_WEBHOOK_SECRET'),
        'prices' => ['starter' => env('RAZORPAY_STARTER_PLAN'), 'professional' => env('RAZORPAY_PROFESSIONAL_PLAN'), 'business' => env('RAZORPAY_BUSINESS_PLAN')],
    ],
];
