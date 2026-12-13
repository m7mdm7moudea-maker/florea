<?php

// «عائلة المتاجر» (docs/FAMILY.md): Rafeeq, Sumu and Floréa. The settings live in Rafeeq (the hub); this store keeps a copy.
// Addresses are fixed here on purpose. The dev_* ones are read outside production only (App\Services\Family\FamilyShops).
return [
    'shop' => env('FAMILY_SHOP_ID', 'florea'),
    'hub_url' => env('FAMILY_HUB_URL', ''),
    'key' => env('FAMILY_KEY', ''),
    'sign_key' => env('FAMILY_SIGN_KEY', ''),

    'shops' => [
        'rafeeq' => ['name' => 'رفيق', 'url' => 'https://rafeeqbooks.com'],
        'sumu' => ['name' => 'سُمو', 'url' => 'https://sumuhijab.com'],
        'florea' => ['name' => 'فلوريا', 'url' => 'https://florea.rafeeqbooks.com', 'api' => 'https://florea-admin.rafeeqbooks.com'],
    ],
    'dev_urls' => array_filter([
        'rafeeq' => env('FAMILY_URL_RAFEEQ'),
        'sumu' => env('FAMILY_URL_SUMU'),
        'florea' => env('FAMILY_URL_FLOREA'),
    ]),
    'dev_api_florea' => env('FAMILY_API_FLOREA'),

    'timeout' => 3,             // seconds, every request to the hub
    'refresh_minutes' => 10,    // the copy is pulled again after this long, behind a visitor's response
    'retry_minutes' => 2,       // … and this long after a pull that failed
    'max_age_hours' => 24,      // an older copy (or an older product inside it) is not shown
    'max_bytes' => 1_000_000,
];
