<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Mesas
            ['name' => 'Ver Mesas', 'slug' => 'mesas.ver', 'group' => 'Mesas'],
            ['name' => 'Crear/Editar Mesas', 'slug' => 'mesas.crear', 'group' => 'Mesas'],
            ['name' => 'Abrir/Cerrar Sesión Mesa', 'slug' => 'mesas.sesion', 'group' => 'Mesas'],
            // Cuentas
            ['name' => 'Gestionar Cuentas', 'slug' => 'cuentas.gestionar', 'group' => 'Cuentas'],
            // Comandas
            ['name' => 'Crear Comandas', 'slug' => 'comandas.crear', 'group' => 'Comandas'],
            ['name' => 'Modificar Comandas', 'slug' => 'comandas.modificar', 'group' => 'Comandas'],
            ['name' => 'Cancelar Comandas', 'slug' => 'comandas.cancelar', 'group' => 'Comandas'],
            // Cocina / KDS
            ['name' => 'Ver KDS', 'slug' => 'kds.ver', 'group' => 'Cocina'],
            ['name' => 'Gestionar Preparación', 'slug' => 'kds.gestionar', 'group' => 'Cocina'],
            // Inventario
            ['name' => 'Ver Inventario', 'slug' => 'inventario.ver', 'group' => 'Inventario'],
            ['name' => 'Ajustar Stock', 'slug' => 'inventario.ajustar', 'group' => 'Inventario'],
            ['name' => 'Gestionar Recetas', 'slug' => 'inventario.recetas', 'group' => 'Inventario'],
            ['name' => 'Registrar Mermas', 'slug' => 'inventario.mermas', 'group' => 'Inventario'],
            ['name' => 'Gestionar Compras', 'slug' => 'inventario.compras', 'group' => 'Inventario'],
            // Ventas
            ['name' => 'Cobrar Cuentas', 'slug' => 'ventas.cobrar', 'group' => 'Ventas'],
            ['name' => 'Anular Ventas', 'slug' => 'ventas.anular', 'group' => 'Ventas'],
            // Reportes
            ['name' => 'Ver Reportes', 'slug' => 'reportes.ver', 'group' => 'Reportes'],
            // Admin
            ['name' => 'Administrar Usuarios y Roles', 'slug' => 'usuarios.administrar', 'group' => 'Administración'],
            ['name' => 'Configuración General', 'slug' => 'configuracion.administrar', 'group' => 'Administración'],
            ['name' => 'Ver Auditoría', 'slug' => 'auditoria.ver', 'group' => 'Auditoría'],
        ];

        $permissionModels = [];
        foreach ($permissions as $p) {
            $permissionModels[$p['slug']] = Permission::firstOrCreate(['slug' => $p['slug']], $p);
        }

        $roles = [
            'ADMINISTRADOR' => [
                'name' => 'Administrador',
                'slug' => 'admin',
                'description' => 'Acceso total al sistema',
                'permissions' => array_keys($permissionModels),
            ],
            'SUPERVISOR' => [
                'name' => 'Supervisor',
                'slug' => 'supervisor',
                'description' => 'Control operativo, reportes y aprobaciones',
                'permissions' => ['mesas.ver', 'mesas.sesion', 'cuentas.gestionar', 'comandas.crear', 'comandas.modificar', 'comandas.cancelar', 'kds.ver', 'inventario.ver', 'ventas.cobrar', 'reportes.ver'],
            ],
            'MESERO' => [
                'name' => 'Mesero',
                'slug' => 'mesero',
                'description' => 'Atención a mesas, cuentas y comandas',
                'permissions' => ['mesas.ver', 'mesas.sesion', 'cuentas.gestionar', 'comandas.crear', 'comandas.modificar'],
            ],
            'CAJERO' => [
                'name' => 'Cajero',
                'slug' => 'cajero',
                'description' => 'Cierre de cuentas y cobros',
                'permissions' => ['mesas.ver', 'cuentas.gestionar', 'ventas.cobrar'],
            ],
            'COCINA_CALIENTE' => [
                'name' => 'Cocina Caliente',
                'slug' => 'cocina_caliente',
                'description' => 'Operador de KDS Cocina Caliente',
                'permissions' => ['kds.ver', 'kds.gestionar'],
            ],
            'COCINA_FRIA' => [
                'name' => 'Cocina Fría',
                'slug' => 'cocina_fria',
                'description' => 'Operador de KDS Cocina Fría',
                'permissions' => ['kds.ver', 'kds.gestionar'],
            ],
            'BARRA' => [
                'name' => 'Barra',
                'slug' => 'barra',
                'description' => 'Operador de KDS Barra y Bebidas',
                'permissions' => ['kds.ver', 'kds.gestionar'],
            ],
            'ALMACEN' => [
                'name' => 'Almacén',
                'slug' => 'almacen',
                'description' => 'Gestión de stock, compras y mermas',
                'permissions' => ['inventario.ver', 'inventario.ajustar', 'inventario.recetas', 'inventario.mermas', 'inventario.compras'],
            ],
        ];

        foreach ($roles as $rData) {
            $role = Role::firstOrCreate(['slug' => $rData['slug']], [
                'name' => $rData['name'],
                'description' => $rData['description'],
            ]);
            $pIds = [];
            foreach ($rData['permissions'] as $slug) {
                if (isset($permissionModels[$slug])) {
                    $pIds[] = $permissionModels[$slug]->id;
                }
            }
            $role->permissions()->sync($pIds);
        }
    }
}
