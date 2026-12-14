<?php

namespace App\Services\Family;

use Carbon\CarbonImmutable;

/**
 * One part of the dashboard's screen, turned into the shape the hub takes (PUT admin/state). The hub checks everything again; what is
 * checked here is what the admin can fix in plain words before a trip to the hub.
 */
class FamilyForm
{
    /** @var array<string, string> path inside the part => what is wrong */
    public array $errors = [];

    /** @return array<string, mixed> */
    public function part(string $part, array $in): array
    {
        $this->errors = [];
        $on = ($in['enabled'] ?? false) === true;
        $items = fn (callable $read) => array_map($read, $this->rows($in['items'] ?? []), array_keys($this->rows($in['items'] ?? [])));

        return match ($part) {
            'home' => ['enabled' => $on, 'shops_shown_on' => $this->shops($in['shops_shown_on'] ?? [])],
            'strip' => ['enabled' => $on, 'shops_shown_on' => $this->shops($in['shops_shown_on'] ?? []), 'title' => $this->text($in, 'title', '', $on ? 'اكتب عنوان الشريط بالعربي.' : null)],
            'matches' => ['enabled' => $on, 'items' => $items($this->match(...))],
            'campaign' => $this->campaign($in, $on),
            'bundles' => ['enabled' => $on, 'items' => $items($this->bundle(...))],
            'offers' => ['enabled' => $on, 'items' => $items($this->offer(...))],
            'looks' => ['enabled' => $on, 'items' => $items($this->look(...))],
        };
    }

    /** Which product is which piece is drawn in the picture itself, so it is not sent: only what may change. */
    private function look(array $l, int $i): array
    {
        $at = "items.{$i}.";
        $layers = array_map(fn ($x) => ['key' => (string) ($x['key'] ?? ''), 'enabled' => ($x['enabled'] ?? false) === true], $this->rows($l['layers'] ?? []));
        if (($l['enabled'] ?? false) === true && count(array_filter($layers, fn ($x) => $x['enabled'])) < 2) {
            $this->errors[$at.'layers'] = 'شغّل قطعتين على الأقل، أو اقفل المشهد.';
        }

        return ['slug' => (string) ($l['slug'] ?? ''), 'enabled' => ($l['enabled'] ?? false) === true, 'title' => $this->text($l, 'title', $at, 'اكتب اسم المشهد بالعربي.')] + $this->dates($l, $at) + ['layers' => $layers];
    }

    private function match(array $m, int $i): array
    {
        $at = "items.{$i}.";
        $type = in_array($m['on_type'] ?? null, ['product', 'category', 'any'], true) ? $m['on_type'] : 'any';
        $ref = $type === 'any' ? null : (string) ($m['on_ref'] ?? '');
        if ($ref === '') {
            $this->errors[$at.'on_ref'] = $type === 'product' ? 'اختار المنتج اللي الكارت هيظهر في صفحته.' : 'اختار القسم: دوّر على أي منتج منه.';
        }

        return $this->id($m) + [
            'on_shop' => $this->shop($m['on_shop'] ?? null), 'on_type' => $type, 'on_ref' => $ref,
            'label' => $this->text($m, 'label', $at) ?? ['ar' => 'يكمّل اختيارك', 'en' => 'Goes well with it'], 'note' => $this->text($m, 'note', $at),
            'product' => $this->product($m['product'] ?? null, $at.'product', 'اختار المنتج اللي هيظهر في الكارت.'),
        ];
    }

    private function campaign(array $c, bool $on): array
    {
        $picks = [];
        foreach ($this->rows($c['picks'] ?? []) as $i => $p) {
            $product = $this->product($p['product'] ?? null, "picks.{$i}.product", 'اختار المنتج أو شيل السطر.');
            $picks[] = ['shop' => $product['shop'] ?? null, 'product' => $product];
        }
        if ($on && $picks === []) {
            $this->errors['picks'] = 'ضيف منتج واحد على الأقل للحملة.';
        }

        return ['enabled' => $on, 'slug' => $this->slug($c, 'campaign'), 'title' => $this->text($c, 'title', '', $on ? 'اكتب اسم الحملة بالعربي.' : null), 'blurb' => $this->text($c, 'blurb', '')]
            + $this->dates($c, '') + ['picks' => $picks];
    }

    private function bundle(array $b, int $i): array
    {
        $at = "items.{$i}.";
        $parts = [];
        foreach ($this->rows($b['parts'] ?? []) as $k => $p) {
            $product = $this->product($p['product'] ?? null, "{$at}parts.{$k}.product", 'اختار المنتج.');
            $parts[] = ['shop' => $product['shop'] ?? null, 'qty' => max(1, min(20, (int) ($p['qty'] ?? 1))), 'product' => $product];
        }
        if ($parts === []) {
            $this->errors[$at.'parts'] = 'اختار منتج واحد على الأقل للهدية.';
        }

        return $this->id($b) + ['slug' => $this->slug($b, 'gift', $i), 'enabled' => ($b['enabled'] ?? false) === true, 'title' => $this->text($b, 'title', $at, 'اكتب اسم الهدية بالعربي.'), 'blurb' => $this->text($b, 'blurb', $at)]
            + $this->dates($b, $at) + ['parts' => $parts, 'offer_id' => is_int($b['offer_id'] ?? null) ? $b['offer_id'] : null];
    }

    private function offer(array $o, int $i): array
    {
        $at = "items.{$i}.";
        $to = $this->shop($o['redeem_shop'] ?? null);
        $from = array_values(array_diff($this->shops($o['issuer_shops'] ?? []), [$to]));
        if ($from === []) {
            $this->errors[$at.'issuer_shops'] = 'اختار المتجر اللي العميل بيطلب منه وياخد الكود. لازم يكون غير المتجر اللي الكود بيتصرف فيه.';
        }
        $b = is_array($o['benefit'] ?? null) ? $o['benefit'] : [];
        $type = in_array($b['type'] ?? null, ['fixed', 'percent', 'gift'], true) ? $b['type'] : 'fixed';
        $value = $type === 'gift' ? null : $this->number($b['value'] ?? null, $at.'benefit.value', 1, $type === 'percent' ? 100 : 100000, $type === 'percent' ? 'اكتب نسبة من ١ لـ ١٠٠.' : 'اكتب قيمة الخصم بالجنيه.');
        $max = $type === 'percent' && ($b['max_discount'] ?? null) !== null && $b['max_discount'] !== '' ? $this->number($b['max_discount'], $at.'benefit.max_discount', 1, 100000, 'اكتب أقصى خصم بالجنيه، أو سيبها فاضية.') : null;

        return $this->id($o) + [
            'enabled' => ($o['enabled'] ?? false) === true, 'issuer_shops' => $from, 'redeem_shop' => $to,
            'issue_on' => ($o['issue_on'] ?? null) === 'placed' ? 'placed' : 'delivered',
            'source_min_spend' => $this->number($o['source_min_spend'] ?? 0, $at.'source_min_spend', 0, 1000000, 'اكتب رقم بالجنيه، أو صفر.'),
            'benefit' => ['type' => $type, 'value' => $value, 'max_discount' => $max, 'gift_label' => $type === 'gift' ? $this->text($b, 'gift_label', $at.'benefit.', 'اكتب الهدية إيه بالعربي.') : null],
            'redeem_min_spend' => $this->number($o['redeem_min_spend'] ?? 0, $at.'redeem_min_spend', 0, 1000000, 'اكتب رقم بالجنيه، أو صفر.'),
        ] + $this->dates($o, $at) + [
            'token_ttl_days' => $this->number($o['token_ttl_days'] ?? 14, $at.'token_ttl_days', 1, 365, 'اكتب عدد الأيام من ١ لـ ٣٦٥.'),
            'title' => $this->text($o, 'title', $at, 'اكتب اسم العرض بالعربي.'), 'terms' => $this->text($o, 'terms', $at, 'اكتب شروط العرض بالعربي. العميل بيقراها مع الكود.'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rows(mixed $v): array
    {
        return is_array($v) ? array_slice(array_values(array_filter($v, 'is_array')), 0, 100) : [];
    }

    /** A new row has no id yet: the hub gives it one. */
    private function id(array $row): array
    {
        return is_int($row['id'] ?? null) ? ['id' => $row['id']] : [];
    }

    private function shop(mixed $v): string
    {
        return FamilyShops::known($v) ? $v : FamilyShops::me();
    }

    private function shops(mixed $v): array
    {
        return array_values(array_filter(FamilyShops::ids(), fn ($id) => is_array($v) && in_array($id, $v, true)));
    }

    /** {shop, id} only: the hub reads the rest from the shop itself. */
    private function product(mixed $p, string $at, string $missing): ?array
    {
        if (! is_array($p) || ! FamilyShops::known($p['shop'] ?? null) || ! is_scalar($p['id'] ?? null) || (string) $p['id'] === '') {
            $this->errors[$at] = $missing;

            return null;
        }

        return ['shop' => $p['shop'], 'id' => (string) $p['id']];
    }

    private function text(array $row, string $key, string $at, ?string $missing = null): ?array
    {
        $text = FamilyShape::text($row[$key] ?? null);
        if ($text === null && $missing !== null) {
            $this->errors["{$at}{$key}.ar"] = $missing;
        }

        return $text;
    }

    private function number(mixed $v, string $at, int $min, int $max, string $wrong): int
    {
        if (! is_numeric($v) || (int) $v != $v || $v < $min || $v > $max) {
            $this->errors[$at] = $wrong;

            return $min;
        }

        return (int) $v;
    }

    /** The days as written in the dashboard, in Cairo: from the first moment of the first to the last second of the last. */
    private function dates(array $row, string $at): array
    {
        $out = [];
        foreach (['starts_at' => '00:00:00', 'ends_at' => '23:59:59'] as $key => $time) {
            $day = $row[$key] ?? null;
            $out[$key] = null;
            if ($day === null || $day === '') {
                continue;
            }
            $date = is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? CarbonImmutable::createFromFormat('!Y-m-d H:i:s', "{$day} {$time}", 'Africa/Cairo') : null;
            if (! $date || $date->format('Y-m-d') !== $day) {
                $this->errors[$at.$key] = 'اكتب التاريخ صح.';

                continue;
            }
            $out[$key] = $date->toIso8601String();
        }
        if ($out['starts_at'] && $out['ends_at'] && CarbonImmutable::parse($out['ends_at'])->lt(CarbonImmutable::parse($out['starts_at']))) {
            $this->errors[$at.'ends_at'] = 'آخر يوم لازم يكون بعد أول يوم أو نفس اليوم.';
        }

        return $out;
    }

    /** The word in the page's address. The owner never has to think of one. */
    private function slug(array $row, string $prefix, int $i = 0): string
    {
        $slug = strtolower(trim((string) (is_string($row['slug'] ?? null) ? $row['slug'] : '')));

        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) && strlen($slug) <= 80 ? $slug : $prefix.'-'.CarbonImmutable::now()->format('ymd-His').($i ? "-{$i}" : '');
    }
}
