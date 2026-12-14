<?php

/*
 * Billplz. Shops connect their own accounts in Settings › Payments (stored
 * encrypted per shop). The platform account below collects plan invoices.
 * Bank codes (reference_1) skip the Billplz bank list: leave empty to let
 * customers pick on the Billplz page.
 */
return [
    'platform' => [
        'api_key' => env('BILLPLZ_API_KEY'),
        'x_signature_key' => env('BILLPLZ_X_SIGNATURE_KEY'),
        'collection_id' => env('BILLPLZ_COLLECTION_ID'),
        'sandbox' => (bool) env('BILLPLZ_SANDBOX', false),
    ],
    // Billplz needs an email or mobile on every bill; guests may give neither.
    'fallback_email' => env('BILLPLZ_FALLBACK_EMAIL', env('MAIL_FROM_ADDRESS', 'payments@kolekoder.com')),
    'duitnow_bank_code' => env('BILLPLZ_DUITNOW_CODE'),
    // Unpaid online orders are cancelled after this many minutes.
    'order_timeout_minutes' => 30,
];
