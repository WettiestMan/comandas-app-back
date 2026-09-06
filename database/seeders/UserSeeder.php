<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

use App\Models\User;
// use App\Models\Role;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Administrador Sistema', 'email' => 'admin@restaurante.com',],
            ['name' => 'Supervisor Turno', 'email' => 'supervisor@restaurante.com',],
            ['name' => 'Carlos Mesero', 'email' => 'mesero@restaurante.com',],
            ['name' => 'Ana Cajera', 'email' => 'caja@restaurante.com',],
            ['name' => 'Chef Juan (Caliente)', 'email' => 'cocina@restaurante.com',],
            ['name' => 'Chef Maria (Fría)', 'email' => 'cocinafria@restaurante.com',],
            ['name' => 'Bartender Luis', 'email' => 'barra@restaurante.com',],
            ['name' => 'Almacenero Pedro', 'email' => 'almacen@restaurante.com',],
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

            /*$role = Role::where('slug', $u['role'])->first();
            if ($role) {
                $user->roles()->sync([$role->id]);
            }*/
        }
    }
}
