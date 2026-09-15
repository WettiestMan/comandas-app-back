<?php

namespace Database\Factories;

use App\Enums\TableStatus;
use App\Models\RestaurantZone;
use App\Models\Table;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Table>
 */
class TableFactory extends Factory
{
    protected $model = Table::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numerify('M-##');

        return [
            'zone_id' => RestaurantZone::factory(),
            'number' => $number,
            'code' => $number,
            'name' => $number,
            'capacity' => 4,
            'status' => TableStatus::Available,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
