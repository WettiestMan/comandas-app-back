<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Administrador Sistema', 'email' => 'admin@restaurante.com', 'role' => 'admin'],
            ['name' => 'Supervisor Turno', 'email' => 'supervisor@restaurante.com', 'role' => 'supervisor'],
            ['name' => 'Carlos Mesero', 'email' => 'mesero@restaurante.com', 'role' => 'mesero'],
            ['name' => 'Ana Cajera', 'email' => 'caja@restaurante.com', 'role' => 'cajero'],
            ['name' => 'Chef Juan (Caliente)', 'email' => 'cocina@restaurante.com', 'role' => 'cocina_caliente'],
            ['name' => 'Chef Maria (Fría)', 'email' => 'cocinafria@restaurante.com', 'role' => 'cocina_fria'],
            ['name' => 'Bartender Luis', 'email' => 'barra@restaurante.com', 'role' => 'barra'],
            ['name' => 'Almacenero Pedro', 'email' => 'almacen@restaurante.com', 'role' => 'almacen'],
        ];

        foreach ($users as $u) {
            $user = User::firstOrCreate(
                ['email' => $u['email']],
                [
                    'name' => $u['name'],
                    'password' => Hash::make('password'),
                    'is_active' => true,
                ]
            );

            $role = Role::query()->where('slug', $u['role'])->first();
            if ($role) {
                $user->roles()->sync([$role->id]);
            }
        }
    }
}
