<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    protected $model = Warehouse::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'code' => 'WH-'.fake()->unique()->numberBetween(1000, 9999),
            'name' => 'Almacén Central / Despensa',
            'description' => 'Almacén principal para recepción de compras y abarrotes',
            'type' => 'GENERAL',
            'is_active' => true,
        ];
    }
}
