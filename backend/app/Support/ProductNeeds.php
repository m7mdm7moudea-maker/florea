<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a product on sale still lacks. One definition for the count in «محتاج منك» (App\Services\Attention), the products list it
 * opens (?need=…) and the cost page, so the number and the list always agree. Hidden products are never in: hiding is a choice.
 */
final class ProductNeeds
{
    public const LABELS = [
        'price' => 'من غير سعر', 'photo' => 'من غير صورة', 'cost' => 'من غير تكلفة', 'text' => 'من غير وصف', 'english' => 'ناقصها الإنجليزي',
    ];

    public static function has(mixed $need): bool
    {
        return is_string($need) && isset(self::LABELS[$need]);
    }

    /** @param Builder<Product> $query */
    public static function apply(Builder $query, string $need): void
    {
        self::onSale($query);
        match ($need) {
            'price' => $query->where('price', '<', 1),
            'photo' => $query->whereJsonLength('images', 0),
            'cost' => $query->whereNull('cost'),
            'text' => $query->whereRaw("TRIM(desc_ar) = ''"),
            // empty, or the Arabic copied into it
            'english' => $query->whereRaw("(TRIM(name_en) = '' OR TRIM(desc_en) = '' OR name_en = name_ar OR desc_en = desc_ar)"),
        };
    }

    /** Switched on, in a category that is switched on. @param Builder<Product> $query */
    public static function onSale(Builder $query): void
    {
        $query->where('visible', true)->whereIn('category_id', Category::query()->where('visible', true)->select('id'));
    }
}
