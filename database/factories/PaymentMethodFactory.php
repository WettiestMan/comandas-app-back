<?php

namespace Database\Factories;

use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentMethod>
 */
class PaymentMethodFactory extends Factory
{
    protected $model = PaymentMethod::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'CASH'.fake()->unique()->numberBetween(1, 9999),
            'name' => 'Efectivo (Caja)',
            'description' => 'Caja Física',
            'requires_reference' => false,
            'allows_change' => true,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
