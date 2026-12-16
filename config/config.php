<?php

declare(strict_types=1);

return [
    'mode' => 'linked',
    'prefix' => '',
    'lookup_url' => env('CUSTOMER_CARDS_LOOKUP_URL'),
    'token_file' => env('CUSTOMER_CARDS_TOKEN_FILE'),
    'brand' => env('CUSTOMER_CARDS_BRAND', 'Member'),
    'apple' => [
        'pass_id' => env('CUSTOMER_CARDS_PASS_ID'),
        'team' => env('CUSTOMER_CARDS_TEAM'),
        'contact' => env('CUSTOMER_CARDS_CONTACT'),
        'certificate' => env('CUSTOMER_CARDS_CERT'),
        'key' => env('CUSTOMER_CARDS_KEY'),
        'chain' => env('CUSTOMER_CARDS_WWDR'),
        'icon' => env('CUSTOMER_CARDS_ICON'),
    ],
    'google' => [
        'class_id' => env('CUSTOMER_CARDS_GOOGLE_CLASS'),
        'credentials' => env('CUSTOMER_CARDS_GOOGLE_CREDENTIALS'),
    ],
];
