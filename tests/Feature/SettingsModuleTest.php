<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CancellationReason;
use App\Models\Ingredient;
use App\Models\OrderStatus;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PreparationArea;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Role;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SettingsModuleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $permissions
     */
    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create([
            'name' => 'Rol '.$user->id,
            'slug' => 'rol-'.$user->id,
        ]);

        foreach ($permissions as $slug) {
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'group' => 'Operación'],
            );
            $role->permissions()->attach($permission);
        }

        $user->roles()->attach($role);

        return $user->fresh();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsUser(array $permissions): User
    {
        $user = $this->userWithPermissions($permissions);
        $this->withToken(Auth::guard('api')->login($user));

        return $user;
    }

    private function actingAsAdmin(): User
    {
        return $this->actingAsUser(['configuracion.administrar']);
    }

    public function test_guest_cannot_read_settings_restaurant(): void
    {
        $this->getJson('/api/settings/restaurant')->assertUnauthorized();
    }

    public function test_returns_403_when_user_lacks_settings_permission(): void
    {
        $this->actingAsUser(['mesas.ver']);

        $this->getJson('/api/settings/restaurant')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_operator_can_read_shared_settings_used_by_tables(): void
    {
        $this->actingAsUser(['mesas.ver', 'ventas.cobrar', 'comandas.cancelar']);
        PaymentMethod::factory()->create(['is_active' => false, 'code' => 'PLIN']);
        Tax::factory()->create(['code' => 'IGV', 'rate' => 0.18]);
        PreparationArea::factory()->create();
        CancellationReason::factory()->create();

        $this->getJson('/api/settings/payment-methods')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.is_active', false);

        $this->getJson('/api/settings/taxes')
            ->assertOk()
            ->assertJsonPath('data.igv_percent', 18)
            ->assertJsonPath('data.include_tax_in_prices', true)
            ->assertJsonPath('data.invoice_prefix', 'B001');

        $this->getJson('/api/settings/kitchen-areas')
            ->assertOk()
            ->assertJsonPath('data.0.warning_percent', 70);

        $this->getJson('/api/settings/reasons?kind=cancellation')
            ->assertOk()
            ->assertJsonPath('data.0.kind', 'cancellation');
    }

    public function test_updates_restaurant_and_rejects_short_tax_id_with_422(): void
    {
        $this->actingAsAdmin();
        Restaurant::factory()->create();

        $this->putJson('/api/settings/restaurant', [
            'commercial_name' => 'Restaurante Sabores del Perú',
            'legal_name' => 'Sabores del Perú Gastronomía S.A.C.',
            'tax_id' => '123',
            'phone' => '+51 (01) 445-6789',
            'email' => 'contacto@saboresdelperu.pe',
            'address' => 'Av. Larco 789, Miraflores, Lima',
            'currency' => 'PEN',
            'currency_symbol' => 'S/',
            'timezone' => 'America/Lima',
            'service_charge_percent' => 10,
            'apply_service_charge_to_all_accounts' => true,
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.tax_id.0', 'Ingresa un RUC / ID fiscal válido.');

        $this->putJson('/api/settings/restaurant', [
            'commercial_name' => 'Restaurante Sabores del Perú',
            'legal_name' => 'Sabores del Perú Gastronomía S.A.C.',
            'tax_id' => '20601234567',
            'phone' => '+51 (01) 445-6789',
            'email' => 'contacto@saboresdelperu.pe',
            'address' => 'Av. Larco 789, Miraflores, Lima',
            'currency' => 'PEN',
            'currency_symbol' => 'S/',
            'timezone' => 'America/Lima',
            'service_charge_percent' => 10,
            'apply_service_charge_to_all_accounts' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.service_charge_percent', 10)
            ->assertJsonPath('data.apply_service_charge_to_all_accounts', true);
    }

    public function test_creates_branch_and_rejects_deleting_the_only_primary(): void
    {
        $this->actingAsAdmin();
        $restaurant = Restaurant::factory()->create();
        $primary = Branch::factory()->create(['restaurant_id' => $restaurant->id, 'is_main' => true]);

        $this->postJson('/api/settings/branches', [
            'name' => 'Sede San Isidro',
            'address' => 'Av. Conquistadores 500, San Isidro',
            'is_primary' => false,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Sede San Isidro')
            ->assertJsonPath('data.zone_count', 0);

        $this->deleteJson('/api/settings/branches/'.$primary->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar la única sede principal.');
    }

    public function test_updates_branch_from_camel_case_payload_and_persists(): void
    {
        $this->actingAsAdmin();
        $restaurant = Restaurant::factory()->create();
        $branch = Branch::factory()->create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Sede Original',
            'address' => 'Av. Larco 100',
            'is_main' => true,
        ]);

        $this->putJson('/api/settings/branches/'.$branch->id, [
            'name' => 'Sede Principal Miraflores',
            'address' => 'Av. Larco 789, Miraflores, Lima',
            'isPrimary' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.id', (string) $branch->id)
            ->assertJsonPath('data.name', 'Sede Principal Miraflores')
            ->assertJsonPath('data.address', 'Av. Larco 789, Miraflores, Lima')
            ->assertJsonPath('data.is_primary', true);

        $this->getJson('/api/settings/branches')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Sede Principal Miraflores')
            ->assertJsonPath('data.0.address', 'Av. Larco 789, Miraflores, Lima')
            ->assertJsonPath('data.0.is_primary', true);

        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'name' => 'Sede Principal Miraflores',
            'address' => 'Av. Larco 789, Miraflores, Lima',
            'is_main' => true,
        ]);
    }

    public function test_kitchen_area_crud_and_409_when_dishes_are_attached(): void
    {
        $this->actingAsAdmin();
        $area = PreparationArea::factory()->create(['name' => 'Postres', 'slug' => 'postres', 'color' => 'orange']);

        $this->postJson('/api/settings/kitchen-areas', [
            'name' => 'Barra',
            'slug' => '',
            'color' => 'green',
            'target_time_minutes' => 12,
            'warning_percent' => 70,
            'delay_percent' => 100,
        ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'barra')
            ->assertJsonPath('data.color', 'green');

        Product::factory()->create(['preparation_area_id' => $area->id]);

        $this->deleteJson('/api/settings/kitchen-areas/'.$area->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar: hay platos asociados a esta área.');
    }

    public function test_dishes_are_paginated_created_duplicated_and_deleted(): void
    {
        $this->actingAsAdmin();
        $area = PreparationArea::factory()->create();

        $create = $this->postJson('/api/settings/dishes', [
            'name' => 'Lomo Saltado',
            'slug' => '',
            'category' => 'Platos Fuertes / Fondos',
            'kitchen_area_id' => (string) $area->id,
            'sale_price' => 38,
            'cost' => 16,
            'time_minutes' => 15,
            'description' => 'Lomo salteado con cebolla, tomate, papas y arroz.',
            'modifiers' => ['Término de Cocción'],
            'allergens' => ['Bean Soya'],
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.name', 'Lomo Saltado')
            ->assertJsonPath('data.slug', 'lomo-saltado')
            ->assertJsonPath('data.sale_price', 38)
            ->assertJsonPath('data.recipe_item_count', 0)
            ->assertJsonPath('data.recipe_items', [])
            ->assertJsonPath('data.modifiers.0', 'Término de Cocción');

        $this->assertMatchesRegularExpression('/^PLT-\d{3}$/', (string) $create->json('data.sku'));

        $dishId = $create->json('data.id');
        $ingredient = Ingredient::factory()->create();

        $this->putJson('/api/settings/dishes/'.$dishId, [
            'name' => 'Lomo Saltado',
            'slug' => 'lomo-saltado',
            'category' => 'Platos Fuertes / Fondos',
            'kitchen_area_id' => (string) $area->id,
            'sale_price' => 38,
            'cost' => 16,
            'time_minutes' => 15,
            'description' => 'Lomo salteado con cebolla, tomate, papas y arroz.',
            'modifiers' => ['Término de Cocción'],
            'allergens' => ['Bean Soya'],
            'recipe_items' => [
                ['supply_id' => (string) $ingredient->id, 'quantity' => 0.16],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.recipe_item_count', 1)
            ->assertJsonPath('data.recipe_items.0.supply_id', (string) $ingredient->id);

        $this->getJson('/api/settings/dishes?search=lomo&page=1&pageSize=8&sortBy=name')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.page_size', 8)
            ->assertJsonPath('data.items.0.id', $dishId)
            ->assertJsonPath('data.items.0.sale_price', 38)
            ->assertJsonPath('data.items.0.time_minutes', 15)
            ->assertJsonPath('data.items.0.recipe_item_count', 1)
            ->assertJsonPath('data.items.0.recipe_items.0.supply_id', (string) $ingredient->id);

        $duplicate = $this->postJson('/api/settings/dishes/'.$dishId.'/duplicate');
        $duplicate->assertCreated()
            ->assertJsonPath('data.slug', 'lomo-saltado-copia');

        $this->deleteJson('/api/settings/dishes/'.$dishId)
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_warehouse_and_supply_crud_and_409_when_supply_exists(): void
    {
        $this->actingAsAdmin();
        $restaurant = Restaurant::factory()->create();
        Branch::factory()->create(['restaurant_id' => $restaurant->id, 'is_main' => true]);

        $warehouse = $this->postJson('/api/settings/warehouses', [
            'name' => 'Almacén de Cocina',
            'description' => 'Stock de insumos en estaciones de cocina',
            'type' => 'COCINA',
        ])->assertCreated()->json('data');

        $this->assertMatchesRegularExpression('/^ALM-\d{3}$/', (string) $warehouse['code']);

        $this->postJson('/api/settings/supplies', [
            'name' => 'Lomo Fino de Res',
            'category' => 'Carnes y Aves',
            'unit' => 'kg',
            'current_stock' => 24,
            'min_stock' => 5,
            'avg_cost' => 42,
            'warehouse_id' => $warehouse['id'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'INS-001')
            ->assertJsonPath('data.warehouse_id', $warehouse['id']);

        $this->getJson('/api/settings/supplies?search=lomo&page=1&pageSize=10&sortBy=name')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.page_size', 10);

        $this->deleteJson('/api/settings/warehouses/'.$warehouse['id'])
            ->assertStatus(409);
    }

    public function test_payment_methods_and_taxes_can_be_updated(): void
    {
        $this->actingAsAdmin();

        $created = $this->postJson('/api/settings/payment-methods', [
            'name' => 'Yape (Digital)',
            'description' => 'Billetera Digital',
            'requires_reference' => true,
            'allows_change' => false,
            'is_active' => true,
        ])->assertCreated();

        $this->assertSame('PAG-001', $created->json('data.code'));

        $this->putJson('/api/settings/payment-methods/'.$created->json('data.id'), [
            'name' => 'Yape (Digital)',
            'description' => 'Billetera Digital',
            'requires_reference' => true,
            'allows_change' => false,
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->putJson('/api/settings/taxes', [
            'igv_percent' => 18,
            'include_tax_in_prices' => true,
            'invoice_prefix' => 'B001',
        ])
            ->assertOk()
            ->assertJsonPath('data.invoice_prefix', 'B001')
            ->assertJsonPath('data.igv_percent', 18);
    }

    public function test_reasons_include_waste_with_prefixed_ids(): void
    {
        $this->actingAsAdmin();

        $waste = $this->postJson('/api/settings/reasons', [
            'kind' => 'waste',
            'name' => 'Insumo vencido / Caducado',
            'description' => '',
            'requires_note' => false,
            'is_active' => true,
        ])->assertCreated();

        $this->assertStringStartsWith('w-', $waste->json('data.id'));
        $this->assertSame('MER-001', $waste->json('data.code'));

        $this->getJson('/api/settings/reasons')
            ->assertOk()
            ->assertJsonPath('data.0.kind', 'waste');
    }

    public function test_order_statuses_are_reordered_by_ids(): void
    {
        $this->actingAsAdmin();
        $first = OrderStatus::factory()->create(['name' => 'Recibido', 'color' => 'blue', 'flow_order' => 1]);
        $second = OrderStatus::factory()->create(['name' => 'En Preparación', 'color' => 'orange', 'flow_order' => 2]);

        $this->patchJson('/api/settings/order-statuses/reorder', [
            'ids' => [(string) $second->id, (string) $first->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.0.id', (string) $second->id)
            ->assertJsonPath('data.0.flow_order', 1)
            ->assertJsonPath('data.1.flow_order', 2);
    }

    public function test_checklist_and_general_flags_round_trip(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/settings/checklist')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'restaurant');

        $this->putJson('/api/settings/general', [
            'system_online' => true,
            'auto_print_kitchen_tickets' => false,
            'require_waiter_confirmation' => true,
            'allow_negative_stock' => false,
            'default_prep_time_minutes' => 20,
        ])
            ->assertOk()
            ->assertJsonPath('data.auto_print_kitchen_tickets', false)
            ->assertJsonPath('data.default_prep_time_minutes', 20);
    }
}
