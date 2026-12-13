<?php

return [
    /*
     | Globally Unique Identifier placed in the Merchant Account Information
     | template of every QR payload. Replace with the identifier assigned to
     | your institution by the Bangla QR scheme / national switch.
     */
    'gui' => env('BQR_GUI', 'BD.BANGLAQR'),

    // EMVCo merchant account template tag (26-51 are available for schemes).
    'account_tag' => env('BQR_ACCOUNT_TAG', '26'),

    // Shared secret used to verify HMAC-SHA256 signatures on PSP / switch callbacks.
    'psp_secret' => env('BQR_PSP_SECRET'),

    // Lets admins post demo payments from the back office. Turn off in production.
    'allow_simulation' => (bool) env('BQR_ALLOW_SIMULATION', true),

    'default_mdr' => 1.50,

    // Third-party API.
    'partner' => [
        'default_expiry_minutes' => 30,   // dynamic QR codes created through the API expire after this unless told otherwise
        'max_amount' => 500000,
    ],

    'refunds' => [
        'window_days' => 30,     // refunds must be requested within this many days of payment
        'return_mdr' => true,    // give the merchant back the MDR share on refunded amounts
    ],

    // Acquirer Officer exception thresholds.
    'risk' => [
        'failure_rate_pct' => 30,   // flag merchants whose failed share is at or above this
        'min_attempts' => 5,        // ...once they have at least this many attempts in the window
        'high_value' => 50000,      // flag single successful payments at or above this (BDT)
    ],

    'currency_numeric' => '050', // BDT (ISO 4217)
    'country' => 'BD',

    'channels' => [
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'rocket' => 'Rocket',
        'upay' => 'Upay',
        'bank_app' => 'Bank app',
        'card' => 'Card',
    ],

    // Merchant Category Codes commonly seen in Bangladesh retail.
    'mcc' => [
        '5411' => 'Grocery & supermarkets',
        '5812' => 'Restaurants',
        '5814' => 'Fast food',
        '5651' => 'Clothing',
        '5732' => 'Electronics',
        '5912' => 'Pharmacies',
        '5942' => 'Book stores',
        '4814' => 'Telecom services',
        '8211' => 'Schools',
        '8299' => 'Education & training',
        '5999' => 'Other retail',
    ],

    // Merchant onboarding workflow (manager panel).
    'onboarding' => [
        'sla_hours' => 48,   // open applications older than this are flagged overdue
        'mdr_min' => 0.50,   // MDR range a manager may grant on approval
        'mdr_max' => 3.00,
        'kyc' => [
            'trade_license' => 'Trade licence verified with the issuing authority',
            'nid' => 'Owner NID verified',
            'bank_account' => 'Settlement bank account verified',
            'address' => 'Business address / premises verified',
        ],
    ],
];
