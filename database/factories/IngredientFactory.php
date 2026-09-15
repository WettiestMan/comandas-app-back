<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\IngredientCategory;
use App\Models\Unit;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ingredient>
 */
class IngredientFactory extends Factory
{
    protected $model = Ingredient::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ingredient_category_id' => IngredientCategory::factory(),
            'unit_id' => Unit::factory(),
            'warehouse_id' => Warehouse::factory(),
            'code' => 'INS-'.fake()->unique()->numberBetween(1000, 9999),
            'name' => 'Lomo Fino de Res',
            'stock_current' => 24,
            'stock_minimum' => 5,
            'average_cost' => 42.00,
            'is_active' => true,
        ];
    }
}
