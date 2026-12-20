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

    // How payment channels are grouped in tables ("Source" column).
    'sources' => [
        'bkash' => 'Mobile wallet', 'nagad' => 'Mobile wallet', 'rocket' => 'Mobile wallet', 'upay' => 'Mobile wallet',
        'bank_app' => 'Bank app', 'card' => 'Card',
    ],

    // Customer portal (people who pay).
    'customer' => [
        'default_monthly_limit' => 50000,
        'default_per_payment_limit' => 20000,
        'max_monthly_limit' => 1000000,
        'max_accounts' => 5,
        'dispute_window_days' => 60,
        'pin_max_attempts' => 5,
        'pin_lock_minutes' => 15,
        // Account verification needs an SMS / issuer integration. Until that exists, "demo" shows the code on screen.
        'demo_verification' => (bool) env('BQR_DEMO_VERIFY', env('APP_ENV') !== 'production'),
        'wallets' => ['bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'upay' => 'Upay'],
    ],

    // Merchant category code -> the spending category a customer sees. Anything else is "Other".
    'categories' => ['5411' => 'Groceries', '5812' => 'Food & dining', '5814' => 'Food & dining', '4111' => 'Transport', '4121' => 'Transport'],

    'dispute_reasons' => [
        'unauthorised' => 'I did not make this payment',
        'duplicate' => 'I was charged twice',
        'not_received' => 'I did not get what I paid for',
        'wrong_amount' => 'The amount is wrong',
        'other' => 'Something else',
    ],

    'support' => ['phone' => env('BQR_SUPPORT_PHONE'), 'email' => env('BQR_SUPPORT_EMAIL'), 'hours' => env('BQR_SUPPORT_HOURS')],

    // Shown on the merchant dashboard ("Daily, 10:00") if settlements really run on a schedule. Leave empty otherwise.
    'settlement' => ['schedule' => env('BQR_SETTLEMENT_SCHEDULE')],

    // Acquiring Officer desk.
    'officer' => ['stale_days' => 3],   // open applications older than this show up in "follow up"
    'visit_purposes' => ['field_verification' => 'Field verification', 'qr_delivery' => 'QR stand delivery', 'training' => 'Merchant training', 'follow_up' => 'Follow-up'],
    'terminal_types' => ['qr_stand' => 'QR stand', 'soundbox' => 'Payment soundbox', 'pos' => 'POS terminal'],

    // Third-party API.
    'partner' => [
        'default_expiry_minutes' => 30,   // dynamic QR codes created through the API expire after this unless told otherwise
        'max_amount' => 500000,
    ],

    'refunds' => [
        'window_days' => 30,     // refunds must be requested within this many days of payment
        'return_mdr' => true,    // give the merchant back the MDR share on refunded amounts
    ],

    // Risk officer exception thresholds.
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
        '4111' => 'Local transport',
        '4121' => 'Taxis & ride-hailing',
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
        // Documents an Acquiring Officer collects from the merchant. The manager still verifies the KYC checks below.
        'documents' => [
            'nid' => 'owner NID copy',
            'trade_licence' => 'trade licence',
            'bank_proof' => 'bank account proof',
            'shop_photo' => 'shop photo',
        ],
        'kyc' => [
            'trade_license' => 'Trade licence verified with the issuing authority',
            'nid' => 'Owner NID verified',
            'bank_account' => 'Settlement bank account verified',
            'address' => 'Business address / premises verified',
        ],
    ],
];
