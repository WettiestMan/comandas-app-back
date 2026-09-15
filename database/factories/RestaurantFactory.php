<?php

namespace Database\Factories;

use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Restaurant>
 */
class RestaurantFactory extends Factory
{
    protected $model = Restaurant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'commercial_name' => 'Restaurante Sabores del Perú',
            'legal_name' => 'Sabores del Perú Gastronomía S.A.C.',
            'tax_id' => '20601234567',
            'phone' => '+51 (01) 445-6789',
            'email' => 'contacto@saboresdelperu.pe',
            'address' => 'Av. Larco 789, Miraflores, Lima',
            'currency' => 'PEN',
            'currency_symbol' => 'S/',
            'timezone' => 'America/Lima',
            'service_charge_percentage' => 0,
            'service_charge_enabled' => false,
            'is_active' => true,
        ];
    }
}
