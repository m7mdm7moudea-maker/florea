<?php

// Public storefront contract. Theme lists mirror the store's theme contract (Ruling R1).
$catalogPath = base_path('../data/catalog.json');
$catalog = is_file($catalogPath) ? json_decode((string) file_get_contents($catalogPath), true) : null;
$catalogTheme = is_array($catalog) && is_array($catalog['settings']['theme'] ?? null) ? $catalog['settings']['theme'] : [];

$options = [
    'mood' => ['romantic', 'night', 'spring'],
    'season' => ['none', 'ramadan', 'valentine', 'mothers-day', 'graduation', 'winter'],
    'scheme' => ['auto', 'light', 'dark'],
];
$defaults = ['mood' => 'romantic', 'season' => 'none', 'scheme' => 'auto'];
foreach ($defaults as $key => $fallback) {
    $value = $catalogTheme[$key] ?? null;
    $defaults[$key] = is_string($value) && in_array($value, $options[$key], true) ? $value : $fallback;
}

return [
    'store_url' => env('STORE_URL', 'http://localhost:8140'),
    'store_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('STORE_ORIGINS', 'http://localhost:8140'))))),
    'setup_token' => env('SETUP_TOKEN'),
    'custom_lead_days' => 7,
    'category_icons' => [
        'chenille-tulip', 'tulip-lamp', 'mini-frame', 'yarn-ball', 'crochet-rose', 'open-gift-box', 'gift-tag',
    ],
    'theme' => [
        'options' => $options,
        'default' => $defaults,
    ],
];
