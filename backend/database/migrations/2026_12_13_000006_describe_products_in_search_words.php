<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Product names that say what the piece is («بوكيه توليب شنيل أزرق ملوكي» and not only its given name), and descriptions
 * that name the occasion it suits. The file holds, per product and field, the text as it was and as it becomes
 * (data/catalog.json already has the new ones). A field changes only while it still holds the old text exactly, so
 * anything the owner wrote in the dashboard stays. Prices, photos, order and what is shown are not touched.
 */
return new class extends Migration
{
    private const FIELDS = ['name_ar', 'name_en', 'desc_ar', 'desc_en'];

    public function up(): void
    {
        $file = database_path('data/2026_12_13_product_texts.json');
        if (! is_file($file)) {
            return;
        }
        $changes = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($changes) {
            foreach (DB::table('products')->whereIn('id', array_keys($changes))->get(['id', ...self::FIELDS]) as $product) {
                $new = [];
                foreach (self::FIELDS as $field) {
                    [$was, $becomes] = $changes[$product->id][$field] ?? [null, null];
                    if ($was !== null && $product->{$field} === $was) {
                        $new[$field] = $becomes;
                    }
                }
                if ($new !== []) {
                    DB::table('products')->where('id', $product->id)->update([...$new, 'updated_at' => now()]);
                }
            }
        });
    }

    public function down(): void
    {
        // The texts are the owner's to edit from here on: nothing is put back.
    }
};
