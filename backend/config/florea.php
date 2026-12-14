<?php

// Public storefront contract. Theme lists mirror the store's theme contract (Ruling R1).
$catalogPath = base_path('../data/catalog.json');
$catalog = is_file($catalogPath) ? json_decode((string) file_get_contents($catalogPath), true) : null;
$catalogTheme = is_array($catalog) && is_array($catalog['settings']['theme'] ?? null) ? $catalog['settings']['theme'] : [];

// Texts and rules of the category and occasion pages (App\Services\StoreCollections), shared with scripts/build-pages.mjs
$collectionsPath = base_path('../data/collections.json');
$collections = is_file($collectionsPath) ? json_decode((string) file_get_contents($collectionsPath), true) : null;

// What each extra product photo shows (App\Services\StorePages::alt)
$altsPath = base_path('../data/alts.json');
$alts = is_file($altsPath) ? json_decode((string) file_get_contents($altsPath), true) : null;

$options = [
    'mood' => ['romantic', 'night', 'spring'],
    'season' => ['none', 'ramadan', 'valentine', 'mothers-day', 'graduation', 'winter'],
    'scheme' => ['auto', 'light', 'dark'],
    'hero' => ['calm', 'bloom'],
];
$defaults = ['mood' => 'romantic', 'season' => 'none', 'scheme' => 'auto', 'hero' => 'calm'];
foreach ($defaults as $key => $fallback) {
    $value = $catalogTheme[$key] ?? null;
    $defaults[$key] = is_string($value) && in_array($value, $options[$key], true) ? $value : $fallback;
}

return [
    'brand_ar' => 'فلوريا',
    'brand_en' => 'Floréa',
    'store_url' => env('STORE_URL', 'http://localhost:8140'),
    // product pages, sitemap.xml and llms.txt are written next to the store's files (App\Services\StorePages)
    'store_dir' => base_path('..'),
    'live_pages' => (bool) env('STORE_LIVE_PAGES', env('APP_ENV') === 'production'),
    'store_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('STORE_ORIGINS', 'http://localhost:8140'))))),
    'setup_token' => env('SETUP_TOKEN'),
    'custom_lead_days' => 7,
    // «متاجري» in the dashboard: plain links to the owner's other dashboards (no shared sign-in). `current` is this one.
    'stores' => [
        'rafeeq' => ['name' => 'رفيق', 'initial' => 'ر', 'url' => env('STORES_RAFEEQ_URL', 'https://rafeeqbooks.com/admin')],
        'sumu' => ['name' => 'سُمو', 'initial' => 'س', 'url' => env('STORES_SUMU_URL', 'https://sumuhijab.com/admin')],
        'florea' => ['name' => 'فلوريا', 'initial' => 'ف', 'url' => env('STORES_FLOREA_URL', 'https://admin.floreahandmade.com'), 'current' => true],
    ],
    // store accounts: a sign-in lapses after this many days without use; each account keeps its newest devices only
    'account' => [
        'token_days' => 180,
        'max_devices' => 10,
    ],
    // Public photo uploads share a cPanel disk with other sites: cap them and clean orphans.
    'uploads' => [
        'per_ip_per_day' => (int) env('UPLOADS_PER_IP_PER_DAY', 30),
        'global_per_day' => (int) env('UPLOADS_GLOBAL_PER_DAY', 500),
        'orphan_days' => 3,
        'prune_lottery_percent' => 2,
    ],
    'category_icons' => [
        'chenille-tulip', 'tulip-lamp', 'mini-frame', 'yarn-ball', 'crochet-rose', 'open-gift-box', 'gift-tag',
    ],
    // The smaller groups inside a category: the shop's menu and filter buttons. Same ids as GROUPS in assets/js/common.js, which holds the shop's texts.
    'product_groups' => [
        'bouquets' => ['small' => 'صغير', 'medium' => 'وسط', 'large' => 'كبير', 'box' => 'في بوكس وسلة', 'mix' => 'ميكس جوري وتوليب'],
        'accessories' => ['hair' => 'إكسسوارات شعر', 'keys' => 'ميداليات مفاتيح', 'brooches' => 'بروشات وأساور', 'favors' => 'فواصل وتوزيعات'],
        'medals' => ['graduation' => 'تخرج', 'quran' => 'حفظ القرآن', 'sports' => 'بطولات رياضية', 'named' => 'بالاسم والتاريخ'],
    ],
    'collections' => is_array($collections) ? $collections : [],
    // texts of the guides (App\Services\StoreGuides), one file per guide
    'guides_dir' => base_path('../data/guides'),
    'photo_alts' => is_array($alts) ? $alts : [],
    'theme' => [
        'options' => $options,
        'default' => $defaults,
    ],
];
