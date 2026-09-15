<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\PreparationArea;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'category_id' => Category::factory(),
            'preparation_area_id' => PreparationArea::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(),
            'price' => 38.00,
            'cost' => 12.00,
            'tax_rate' => 0.1800,
            'preparation_time_minutes' => 15,
            'is_active' => true,
            'is_available' => true,
            'sort_order' => 0,
        ];
    }
}
