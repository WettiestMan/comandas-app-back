<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class CashRegisterTest extends TestCase
{
    use RefreshDatabase;

    private string $cashierToken;

    private function actingAsCashier(): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Cajero', 'slug' => 'cajero']);
        $permission = Permission::query()->create([
            'name' => 'Cobrar ventas',
            'slug' => 'ventas.cobrar',
            'group' => 'Ventas',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
        $this->cashierToken = JWTAuth::fromUser($user);
        $this->withToken($this->cashierToken);

        return $user;
    }

    public function test_cashier_opens_only_one_shift(): void
    {
        $this->actingAsCashier();

        $this->postJson('/api/cash-register/open', ['opening_amount' => 100])
            ->assertCreated()
            ->assertJsonPath('data.status', 'OPEN')
            ->assertJsonPath('data.opening_amount', 100);

        $this->postJson('/api/cash-register/open', ['opening_amount' => 50])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Turno ya iniciado. Ingresa directamente al módulo de ventas.');
    }

    public function test_cashier_previews_discrepancy_and_closes_shift(): void
    {
        $this->actingAsCashier();
        $this->postJson('/api/cash-register/open', ['opening_amount' => 100])->assertCreated();

        $this->getJson('/api/cash-register/closing-summary')
            ->assertOk()
            ->assertJsonPath('data.expected_amount', 100)
            ->assertJsonPath('data.sales_total', 0);

        $this->postJson('/api/cash-register/close', [
            'counted_breakdown' => ['CASH' => 95],
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'CLOSED')
            ->assertJsonPath('data.discrepancy', -5);

        $this->withToken($this->cashierToken)
            ->getJson('/api/auth/me')
            ->assertOk();
    }
}
