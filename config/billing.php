<?php

return [
    'admins' => array_filter(array_map('trim', explode(',', (string) env('SUPER_ADMIN_IDS', '')))),
    'payouts' => [
        'webhook' => env('RAZORPAYX_WEBHOOK_SECRET'),
        'home' => env('AGENCY_PAYOUT_WORKSPACE_ID'),
        'key' => env('RAZORPAYX_KEY_ID'),
        'secret' => env('RAZORPAYX_KEY_SECRET'),
        'account' => env('RAZORPAYX_ACCOUNT_NUMBER'),
        'funds' => env('RAZORPAYX_RESELLER_FUNDS', ''),
    ],
    'domains' => env('CLIENT_PORTAL_DOMAINS', ''),
    'plans' => [
        'free' => ['usd' => 0, 'inr' => 0, 'customers' => 5, 'invoices' => 10, 'ai' => 10],
        'starter' => ['usd' => 9, 'inr' => 799, 'customers' => 50, 'invoices' => 100, 'ai' => 100],
        'professional' => ['usd' => 29, 'inr' => 2499, 'customers' => 250, 'invoices' => 500, 'ai' => 500],
        'business' => ['usd' => 79, 'inr' => 6499, 'customers' => 1000, 'invoices' => 2000, 'ai' => 2000],
        'reseller' => ['usd' => 149, 'inr' => 11999, 'customers' => 250, 'invoices' => 500, 'ai' => 500, 'workspaces' => 10],
        'enterprise' => ['usd' => 399, 'inr' => 32999, 'customers' => 1000, 'invoices' => 2000, 'ai' => 2000, 'workspaces' => 50],
    ],
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook' => env('STRIPE_WEBHOOK_SECRET'),
        'prices' => ['starter' => env('STRIPE_STARTER_PRICE'), 'professional' => env('STRIPE_PROFESSIONAL_PRICE'), 'business' => env('STRIPE_BUSINESS_PRICE'), 'reseller' => env('STRIPE_RESELLER_PRICE'), 'enterprise' => env('STRIPE_ENTERPRISE_PRICE')],
    ],
    'razorpay' => [
        'key' => env('RAZORPAY_KEY_ID'),
        'secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook' => env('RAZORPAY_WEBHOOK_SECRET'),
        'prices' => ['starter' => env('RAZORPAY_STARTER_PLAN'), 'professional' => env('RAZORPAY_PROFESSIONAL_PLAN'), 'business' => env('RAZORPAY_BUSINESS_PLAN'), 'reseller' => env('RAZORPAY_RESELLER_PLAN'), 'enterprise' => env('RAZORPAY_ENTERPRISE_PLAN')],
    ],
];
