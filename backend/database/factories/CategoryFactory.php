<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id' => 'cat-'.fake()->unique()->numerify('####'),
            'icon' => 'chenille-tulip',
            'name_ar' => 'فئة '.fake()->numerify('##'),
            'name_en' => 'Category '.fake()->numerify('##'),
            'sort' => 0,
            'visible' => true,
        ];
    }
}
