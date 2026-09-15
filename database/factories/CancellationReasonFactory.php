<?php

namespace Database\Factories;

use App\Models\CancellationReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CancellationReason>
 */
class CancellationReasonFactory extends Factory
{
    protected $model = CancellationReason::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'ERR'.fake()->unique()->numberBetween(1, 9999),
            'name' => 'Error al digitar del mesero',
            'requires_note' => false,
            'is_active' => true,
        ];
    }
}
