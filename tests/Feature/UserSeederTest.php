<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_seeder_assigns_the_expected_role_to_each_user(): void
    {
        $this->seed([
            RoleAndPermissionSeeder::class,
            UserSeeder::class,
        ]);

        $expectedRoles = [
            'admin@restaurante.com' => 'admin',
            'supervisor@restaurante.com' => 'supervisor',
            'mesero@restaurante.com' => 'mesero',
            'caja@restaurante.com' => 'cajero',
            'cocina@restaurante.com' => 'cocina_caliente',
            'cocinafria@restaurante.com' => 'cocina_fria',
            'barra@restaurante.com' => 'barra',
            'almacen@restaurante.com' => 'almacen',
        ];

        foreach ($expectedRoles as $email => $roleSlug) {
            $user = User::query()->where('email', $email)->first();

            $this->assertNotNull($user);
            $this->assertTrue($user->hasRole($roleSlug));
            $this->assertCount(1, $user->roles);
        }
    }
}
