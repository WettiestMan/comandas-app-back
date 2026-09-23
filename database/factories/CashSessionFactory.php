<?php

namespace Database\Factories;

use App\Models\CashSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CashSession> */
class CashSessionFactory extends Factory
{
    protected $model = CashSession::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'branch_id' => null,
            'status' => 'OPEN',
            'opening_amount' => 100,
            'opened_at' => now(),
        ];
    }
}
