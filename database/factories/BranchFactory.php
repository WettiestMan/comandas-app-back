<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'code' => 'BR-'.fake()->unique()->numberBetween(1000, 9999),
            'name' => 'Sede Principal Miraflores',
            'address' => 'Av. Larco 789, Miraflores',
            'is_main' => true,
            'is_active' => true,
        ];
    }
}
