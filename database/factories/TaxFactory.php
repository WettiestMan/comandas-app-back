<?php

namespace Database\Factories;

use App\Models\Tax;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tax>
 */
class TaxFactory extends Factory
{
    protected $model = Tax::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'IGV'.fake()->unique()->numberBetween(1, 9999),
            'name' => 'IGV',
            'rate' => 0.1800,
            'is_included_in_price' => true,
            'is_active' => true,
        ];
    }
}
