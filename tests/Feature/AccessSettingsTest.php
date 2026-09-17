<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AccessSettingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsUser(array $permissions): User
    {
        $user = User::factory()->create(['name' => 'Admin QA', 'email' => 'admin-qa@restaurante.com']);
        $role = Role::query()->create([
            'name' => 'Administrador QA',
            'slug' => 'admin-qa',
        ]);

        foreach ($permissions as $slug) {
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'group' => 'Administración'],
            );
            $role->permissions()->attach($permission);
        }

        $user->roles()->attach($role);
        $this->withToken(Auth::guard('api')->login($user));

        return $user->fresh();
    }

    public function test_guest_cannot_list_users(): void
    {
        $this->getJson('/api/settings/users')->assertUnauthorized();
    }

    public function test_returns_403_without_users_permission(): void
    {
        $this->actingAsUser(['mesas.ver']);

        $this->getJson('/api/settings/users')->assertForbidden();
    }

    public function test_users_roles_and_permissions_can_be_managed(): void
    {
        $actor = $this->actingAsUser(['usuarios.administrar']);
        $viewTables = Permission::query()->create([
            'name' => 'Ver Mesas',
            'slug' => 'mesas.ver',
            'group' => 'Mesas',
        ]);
        $openTables = Permission::query()->create([
            'name' => 'Abrir/Cerrar Sesión Mesa',
            'slug' => 'mesas.sesion',
            'group' => 'Mesas',
        ]);

        $createdRole = $this->postJson('/api/settings/roles', [
            'name' => 'Mesero Terraza',
            'description' => 'Atención en terraza',
            'permission_ids' => [(string) $viewTables->id, (string) $openTables->id],
        ])->assertCreated();

        $this->assertSame('MESERO-TERRAZA', $createdRole->json('data.code'));
        $this->assertFalse($createdRole->json('data.is_system'));
        $roleId = $createdRole->json('data.id');

        $this->getJson('/api/settings/permissions')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'mesas.ver']);

        $createdUser = $this->postJson('/api/settings/users', [
            'name' => 'Luis Mesero',
            'email' => 'luis@restaurante.com',
            'password' => 'password1',
            'is_active' => true,
            'role_ids' => [$roleId],
        ])->assertCreated();

        $this->assertSame('Luis Mesero', $createdUser->json('data.name'));
        $this->assertSame('MESERO-TERRAZA', $createdUser->json('data.roles.0.code'));

        $userId = $createdUser->json('data.id');
        $this->putJson('/api/settings/users/'.$userId, [
            'name' => 'Luis Mesero',
            'email' => 'luis@restaurante.com',
            'is_active' => false,
            'role_ids' => [$roleId],
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/settings/users?search=luis&page=1&pageSize=10')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $this->deleteJson('/api/settings/users/'.$userId)->assertOk();

        $this->deleteJson('/api/settings/roles/'.$roleId)->assertOk();

        $this->deleteJson('/api/settings/users/'.$actor->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'No puedes eliminar tu propio usuario.');
    }

    public function test_system_roles_cannot_be_deleted(): void
    {
        $this->actingAsUser(['usuarios.administrar']);
        $role = Role::query()->create([
            'name' => 'Administrador',
            'slug' => 'admin',
        ]);

        $this->deleteJson('/api/settings/roles/'.$role->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar un rol del sistema.');
    }
}
