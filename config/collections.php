<?php

return [
    'workspace_id' => env('INVOICE_WORKSPACE_ID'),
    'recurring_webhook' => env('AGENCY_STRIPE_WEBHOOK_SECRET'),
    'stripe' => [
        'secret' => env('INVOICE_STRIPE_SECRET'),
        'webhook' => env('INVOICE_STRIPE_WEBHOOK_SECRET'),
    ],
    'razorpay' => [
        'key' => env('INVOICE_RAZORPAY_KEY_ID'),
        'secret' => env('INVOICE_RAZORPAY_KEY_SECRET'),
        'account' => env('INVOICE_RAZORPAY_ACCOUNT_ID'),
        'webhook' => env('INVOICE_RAZORPAY_WEBHOOK_SECRET'),
    ],
];
