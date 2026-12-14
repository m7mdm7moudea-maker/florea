<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Popup;
use Illuminate\Support\Facades\DB;

class CatalogImporter
{
    /** @param array<string, mixed> $catalog Same shape as data/catalog.json */
    public function import(array $catalog): void
    {
        DB::transaction(function () use ($catalog) {
            $s = $catalog['settings'] ?? [];
            $theme = $s['theme'] ?? config('florea.theme.default');
            $fields = [
                'whatsapp' => $s['whatsapp'] ?? '201000000000',
                'instagram' => $s['instagram'] ?? '',
                'deposit_percent' => $s['depositPercent'] ?? 50,
                'governorates' => $s['governorates'] ?? [],
                'promo_ar' => $s['promo']['ar'] ?? '',
                'promo_en' => $s['promo']['en'] ?? '',
                'theme' => $theme,
                // a catalog.json without a popup (the older backups) keeps the default one
                'popup' => isset($s['popup']) ? Popup::normalize($s['popup']) : null,
            ];
            $setting = Setting::query()->first();
            $setting ? $setting->update($fields) : Setting::create($fields);

            foreach (array_values($catalog['categories'] ?? []) as $i => $c) {
                Category::updateOrCreate(['id' => $c['id']], [
                    'icon' => $c['icon'] ?? null,
                    'name_ar' => $c['ar'],
                    'name_en' => $c['en'],
                    'sort' => $i,
                ]);
            }

            foreach (array_values($catalog['products'] ?? []) as $i => $p) {
                Product::withTrashed()->updateOrCreate(['id' => $p['id']], [
                    'category_id' => $p['cat'],
                    'sub' => ($p['sub'] ?? '') ?: null,
                    'name_ar' => $p['ar'],
                    'name_en' => $p['en'],
                    'desc_ar' => $p['dAr'] ?? '',
                    'desc_en' => $p['dEn'] ?? '',
                    // a product with a percent off carries the typed prices in `sale` (CatalogExporter)
                    'price' => $p['sale']['price'] ?? $p['price'],
                    'old_price' => isset($p['sale']) ? $p['sale']['old'] : ($p['old'] ?? null),
                    'discount_percent' => $p['sale']['percent'] ?? null,
                    'best' => (bool) ($p['best'] ?? false),
                    'is_new' => (bool) ($p['new'] ?? false),
                    'lead_days' => $p['leadDays'] ?? 3,
                    'images' => array_values($p['images'] ?? []),
                    'sort' => $i,
                ]);
            }

            foreach (array_values($catalog['occasions'] ?? []) as $i => $o) {
                Occasion::updateOrCreate(['id' => $o['id']], [
                    'name_ar' => $o['ar'],
                    'name_en' => $o['en'],
                    'sort' => $i,
                ]);
            }
        });
    }
}
