<?php

// Generates assets/img/og/<id>.jpg (1200x630): the product's first photo whole in the middle, its colours running on at both
// sides, the same card the store draws for photos uploaded from the dashboard (backend/app/Support/ShareCard.php).
// Run: php scripts/build-og-images.php   (needs GD with WebP)

require __DIR__.'/../backend/app/Support/ShareCard.php';

use App\Support\ShareCard;

const LIMIT = 120 * 1024; // tests/check-site.mjs

$root = dirname(__DIR__);
$total = $biggest = 0;
foreach (json_decode((string) file_get_contents($root.'/data/catalog.json'), true)['products'] as $p) {
    $photo = $root.'/'.($p['images'][0] ?? '');
    if (! is_file($photo)) {
        $photo = "{$root}/assets/img/products/{$p['id']}-800.webp";
    }
    $jpeg = ShareCard::photos([$photo], [247, 239, 231], $root.'/assets/icons/app-regular-512.png');
    if ($jpeg === null) {
        throw new RuntimeException("{$p['id']}: cannot read {$photo}");
    }
    file_put_contents("{$root}/assets/img/og/{$p['id']}.jpg", $jpeg);
    $total += strlen($jpeg);
    $biggest = max($biggest, strlen($jpeg));
}
echo 'total '.intdiv($total, 1024).' KB, max '.intdiv($biggest, 1024)." KB\n";
exit($biggest < LIMIT ? 0 : 1);
