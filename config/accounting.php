<?php

return [
    'workspace' => env('ACCOUNTING_WORKSPACE_ID'),
    'quickbooks' => [
        'account' => env('QBO_REALM_ID'), 'client' => env('QBO_CLIENT_ID'), 'secret' => env('QBO_CLIENT_SECRET'), 'refresh' => env('QBO_REFRESH_TOKEN'), 'sandbox' => env('QBO_SANDBOX', true),
    ],
    'xero' => [
        'account' => env('XERO_TENANT_ID'), 'client' => env('XERO_CLIENT_ID'), 'secret' => env('XERO_CLIENT_SECRET'), 'refresh' => env('XERO_REFRESH_TOKEN'),
    ],
    'zoho' => [
        'account' => env('ZOHO_ORGANIZATION_ID'), 'client' => env('ZOHO_CLIENT_ID'), 'secret' => env('ZOHO_CLIENT_SECRET'), 'refresh' => env('ZOHO_REFRESH_TOKEN'), 'region' => env('ZOHO_REGION', 'com'),
    ],
];
