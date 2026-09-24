<?php

namespace Database\Factories;

use App\Models\Allergen;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Allergen>
 */
class AllergenFactory extends Factory
{
    protected $model = Allergen::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Soya',
            'code' => 'SOY'.fake()->unique()->numberBetween(1, 9999),
            'contains_label' => 'salsa de soya',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
