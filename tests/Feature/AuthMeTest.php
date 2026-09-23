<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_me_returns_the_authenticated_session_without_a_token(): void
    {
        $user = User::factory()->create([
            'name' => 'Almacenero Pedro',
            'email' => 'almacen@restaurante.com',
        ]);

        $permission = Permission::query()->create([
            'name' => 'Ver Inventario',
            'slug' => 'inventario.ver',
            'group' => 'Inventario',
        ]);

        $role = Role::query()->create([
            'name' => 'Almacén',
            'slug' => 'almacen',
            'description' => 'Gestión de stock',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $token = $this->postJson('/api/auth/login', [
            'email' => 'almacen@restaurante.com',
            'password' => 'password',
        ])->assertOk()
            ->json('data.token');

        $this->assertIsString($token);
        $this->assertGreaterThan(20, strlen($token));

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'OK')
            ->assertJsonMissingPath('data.token')
            ->assertJsonMissingPath('data.token_type')
            ->assertJsonMissingPath('data.expires_in')
            ->assertJsonPath('data.user.email', 'almacen@restaurante.com')
            ->assertJsonPath('data.roles.0.code', 'ALMACEN')
            ->assertJsonPath('data.permissions.0', 'inventario.ver')
            ->assertJsonPath('data.default_route', '/inventory');
    }

    public function test_login_returns_a_jwt_when_remember_is_omitted_null_or_false(): void
    {
        $user = User::factory()->create([
            'email' => 'almacen@restaurante.com',
        ]);

        foreach ([[], ['remember' => null], ['remember' => false]] as $remember) {
            $response = $this->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'password',
                ...$remember,
            ]);

            $response->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.token_type', 'Bearer');

            $this->assertIsString($response->json('data.token'));
            $this->assertNotSame('1', $response->json('data.token'));
        }
    }
}
