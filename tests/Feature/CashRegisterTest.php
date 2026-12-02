<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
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
        $role = Role::query()->firstOrCreate(['slug' => 'cajero'], ['name' => 'Cajero']);
        $permission = Permission::query()->firstOrCreate(
            ['slug' => 'ventas.cobrar'],
            ['name' => 'Cobrar ventas', 'group' => 'Ventas'],
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $user->roles()->attach($role);
        $this->cashierToken = JWTAuth::fromUser($user);
        $this->withToken($this->cashierToken);

        return $user;
    }

    private function actingAsAdministrator(): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Administrator', 'slug' => 'admin']);
        $user->roles()->attach($role);
        $this->withToken(JWTAuth::fromUser($user));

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

    public function test_cashier_cannot_access_cash_session_history(): void
    {
        app(RoleAndPermissionSeeder::class)->run();
        $this->actingAsCashier();
        $session = CashSession::factory()->create();

        $this->getJson('/api/cash-register/sessions/'.$session->id)
            ->assertForbidden();

        $this->getJson('/api/cash-register/sessions')
            ->assertForbidden();
    }

    public function test_closed_sessions_apply_filters_before_paginating(): void
    {
        $this->actingAsAdministrator();
        $cashier = User::factory()->create();
        $otherCashier = User::factory()->create();

        CashSession::factory()->for($cashier)->create([
            'status' => 'CLOSED',
            'opened_at' => '2026-06-10 09:00:00',
            'closed_at' => '2026-06-10 10:00:00',
            'discrepancy' => -5,
        ]);
        $latestMatchingSession = CashSession::factory()->for($cashier)->create([
            'status' => 'CLOSED',
            'opened_at' => '2026-06-11 09:00:00',
            'closed_at' => '2026-06-11 10:00:00',
            'discrepancy' => 5,
        ]);
        CashSession::factory()->for($cashier)->create([
            'status' => 'CLOSED',
            'opened_at' => '2026-06-12 09:00:00',
            'closed_at' => '2026-06-12 10:00:00',
            'discrepancy' => 0,
        ]);
        CashSession::factory()->for($otherCashier)->create([
            'status' => 'CLOSED',
            'opened_at' => '2026-06-12 09:00:00',
            'closed_at' => '2026-06-12 10:00:00',
            'discrepancy' => 5,
        ]);
        CashSession::factory()->for($cashier)->create([
            'status' => 'CLOSED',
            'opened_at' => '2026-06-13 09:00:00',
            'closed_at' => '2026-06-13 10:00:00',
            'discrepancy' => 5,
        ]);

        $this->getJson('/api/cash-register/sessions?'.http_build_query([
            'from' => '2026-06-10',
            'to' => '2026-06-12',
            'cashier_id' => $cashier->id,
            'differences_only' => '1',
            'per_page' => 1,
            'page' => 1,
        ]))
            ->assertOk()
            ->assertJsonPath('data.data.0.id', (string) $latestMatchingSession->id)
            ->assertJsonPath('data.data.0.username', $cashier->name)
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.meta.per_page', 1)
            ->assertJsonPath('data.meta.last_page', 2);
    }

    public function test_role_with_all_permissions_can_access_all_cash_sessions(): void
    {
        app(RoleAndPermissionSeeder::class)->run();
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Full Access', 'slug' => 'full-access']);
        $role->permissions()->sync(Permission::query()->pluck('id'));
        $user->roles()->attach($role);
        $this->withToken(JWTAuth::fromUser($user));

        $session = CashSession::factory()->for($user)->create(['status' => 'CLOSED']);

        $this->getJson('/api/cash-register/sessions?cashier_id='.$session->user_id)
            ->assertOk()
            ->assertJsonPath('data.data.0.id', (string) $session->id)
            ->assertJsonPath('data.data.0.username', $user->name);

        $this->getJson('/api/cash-register/sessions/'.$session->id)
            ->assertOk()
            ->assertJsonPath('data.id', (string) $session->id)
            ->assertJsonPath('data.username', $user->name);
    }
}
