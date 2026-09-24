<?php

namespace Database\Factories;

use App\Models\RestaurantZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantZone>
 */
class RestaurantZoneFactory extends Factory
{
    protected $model = RestaurantZone::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Salón Principal',
            'description' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
