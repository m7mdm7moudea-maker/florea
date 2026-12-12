<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numerify('####');

        return [
            'id' => 'product-'.$n,
            'category_id' => Category::factory(),
            'name_ar' => 'منتج '.$n,
            'name_en' => 'Product '.$n,
            'desc_ar' => 'وصف المنتج',
            'desc_en' => 'Product description',
            'price' => 500,
            'old_price' => null,
            'best' => false,
            'is_new' => false,
            'visible' => true,
            'lead_days' => 3,
            'images' => ['assets/img/products/product-'.$n.'-800.webp'],
            'sort' => 0,
        ];
    }
}
