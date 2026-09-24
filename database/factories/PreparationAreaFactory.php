<?php

namespace Database\Factories;

use App\Models\PreparationArea;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PreparationArea>
 */
class PreparationAreaFactory extends Factory
{
    protected $model = PreparationArea::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->randomElement(['Cocina Caliente', 'Cocina Fría', 'Barra']).' '.fake()->unique()->numberBetween(1, 999);

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'color' => 'red',
            'is_active' => true,
            'sort_order' => 0,
            'target_time_minutes' => 15,
            'warning_percentage' => 70,
            'delayed_percentage' => 100,
        ];
    }
}
