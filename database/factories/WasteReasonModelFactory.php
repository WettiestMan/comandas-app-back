<?php

namespace Database\Factories;

use App\Models\WasteReasonModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WasteReasonModel>
 */
class WasteReasonModelFactory extends Factory
{
    protected $model = WasteReasonModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'WASTE-'.fake()->unique()->numberBetween(1000, 9999),
            'name' => 'Insumo vencido / Caducado',
            'description' => null,
            'requires_note' => false,
            'is_active' => true,
        ];
    }
}
