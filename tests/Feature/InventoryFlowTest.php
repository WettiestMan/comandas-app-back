<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementReason;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\IngredientCategory;
use App\Models\InventoryMovement;
use App\Models\Permission;
use App\Models\PreparationArea;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Table;
use App\Models\Unit;
use App\Models\User;
use App\Models\Waste;
use App\Models\WasteReasonModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class InventoryFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsOperator(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create([
            'name' => 'Operador '.$user->id,
            'slug' => 'operador-'.$user->id,
        ]);
        foreach ($permissions as $slug) {
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'group' => 'Operación'],
            );
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role);
        $this->withToken(Auth::guard('api')->login($user));

        return $user->fresh();
    }

    /**
     * @return array{item_id: string, ingredient: Ingredient, product: Product, grams: Unit}
     */
    private function sentPreparedDish(int $quantity = 3, float $recipeKg = 0.2, float $stock = 10): array
    {
        $this->actingAsOperator([
            'mesas.ver',
            'mesas.sesion',
            'cuentas.gestionar',
            'comandas.crear',
            'comandas.modificar',
            'kds.ver',
            'kds.gestionar',
            'inventario.ver',
            'inventario.mermas',
            'inventario.ajustar',
            'ventas.cobrar',
        ]);

        $kg = Unit::query()->create(['name' => 'Kilogramo', 'abbreviation' => 'kg', 'type' => 'weight', 'conversion_factor' => 1]);
        $grams = Unit::query()->create([
            'name' => 'Gramo',
            'abbreviation' => 'g',
            'type' => 'weight',
            'base_unit_id' => $kg->id,
            'conversion_factor' => 0.001,
        ]);
        $category = IngredientCategory::factory()->create(['name' => 'Carnes y Aves']);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Lomo Fino de Res',
            'code' => 'INS-0001',
            'unit_id' => $kg->id,
            'ingredient_category_id' => $category->id,
            'stock_current' => $stock,
            'stock_minimum' => 5,
            'average_cost' => 42,
        ]);
        $hot = PreparationArea::factory()->create(['name' => 'Cocina Caliente', 'slug' => 'cocina-caliente']);
        $product = Product::factory()->create([
            'name' => 'Lomo Saltado',
            'category_id' => Category::factory()->create(['name' => 'Fondos'])->id,
            'preparation_area_id' => $hot->id,
            'price' => 38,
        ]);
        $recipe = Recipe::query()->create([
            'product_id' => $product->id,
            'yield_quantity' => 1,
            'is_active' => true,
        ]);
        $recipe->items()->create([
            'ingredient_id' => $ingredient->id,
            'quantity' => $recipeKg,
            'unit_id' => $kg->id,
        ]);

        $table = Table::factory()->create();
        $waiter = User::factory()->create();
        $opened = $this->postJson('/api/tables/'.$table->id.'/open', [
            'diner_count' => 2,
            'waiter_id' => (string) $waiter->id,
            'service_mode' => 'AS_READY',
        ])->assertCreated()->json('data');
        $orderId = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session']['id']])->json('data.id');
        $this->postJson('/api/orders/'.$orderId.'/items', [
            'account_id' => $opened['accounts'][0]['id'],
            'product_id' => (string) $product->id,
            'quantity' => $quantity,
        ])->assertCreated();
        $itemId = $this->postJson('/api/orders/'.$orderId.'/send')->assertOk()->json('data.items.0.id');

        return compact('itemId', 'ingredient', 'product', 'grams') + ['item_id' => $itemId, 'kg' => $kg];
    }

    public function test_start_consumes_recipe_incrementally_and_ready_does_not_deduct_again(): void
    {
        $floor = $this->sentPreparedDish();
        $ingredient = $floor['ingredient'];

        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start', [
            'quantity' => 1,
            'idempotency_key' => 'start-1',
        ])->assertOk();

        $ingredient->refresh();
        $this->assertEquals(9.8, (float) $ingredient->stock_current);
        $this->assertSame(1, InventoryMovement::query()->count());
        $this->assertSame(InventoryMovementReason::Consumption, InventoryMovement::query()->first()->reason);

        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start', [
            'quantity' => 1,
            'idempotency_key' => 'start-1',
        ])->assertOk();
        $this->assertSame(1, InventoryMovement::query()->count());
        $this->assertEquals(9.8, (float) $ingredient->fresh()->stock_current);

        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start', [
            'quantity' => 2,
            'idempotency_key' => 'start-2',
        ])->assertOk();
        $this->assertSame(2, InventoryMovement::query()->count());
        $this->assertEquals(9.4, (float) $ingredient->fresh()->stock_current);
        $this->assertEqualsWithDelta(0.6, (float) InventoryMovement::query()->get()->sum(fn ($row) => abs((float) $row->quantity)), 0.0001);

        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/ready')->assertOk();
        $this->assertSame(2, InventoryMovement::query()->count());
        $this->assertEquals(9.4, (float) $ingredient->fresh()->stock_current);

        $kardex = $this->getJson('/api/inventory/kardex?ingredient_id='.$ingredient->id)->assertOk()->json('data');
        $this->assertCount(2, $kardex['items']);
        $this->assertSame('Consumo de preparación', $kardex['items'][0]['reason_label']);
        $this->assertEquals(10, $kardex['items'][0]['stock_before']);
        $this->assertEquals(9.8, $kardex['items'][0]['stock_after']);
        $this->assertEquals(9.8, $kardex['items'][1]['stock_before']);
        $this->assertEquals(9.4, $kardex['items'][1]['stock_after']);
    }

    public function test_grams_convert_to_kilograms(): void
    {
        $floor = $this->sentPreparedDish(1, 0.2, 5);
        $floor['product']->recipe->items()->update([
            'quantity' => 200,
            'unit_id' => $floor['grams']->id,
        ]);

        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start')->assertOk();
        $this->assertEquals(4.8, (float) $floor['ingredient']->fresh()->stock_current);
    }

    public function test_missing_recipe_blocks_start(): void
    {
        $floor = $this->sentPreparedDish(1);
        Recipe::query()->where('product_id', $floor['product']->id)->delete();

        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Este producto no tiene receta configurada. No se puede iniciar la preparación.');
        $this->assertSame(0, InventoryMovement::query()->count());
        $this->assertEquals(10, (float) $floor['ingredient']->fresh()->stock_current);
    }

    public function test_insufficient_stock_rolls_back_start(): void
    {
        $floor = $this->sentPreparedDish(3, 0.2, 0.1);

        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start', ['quantity' => 1])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'Stock insuficiente de Lomo Fino de Res. Se requieren 0.2 kg y hay 0.1 kg.']);
        $this->assertSame(0, InventoryMovement::query()->count());
        $this->assertEquals(0.1, (float) $floor['ingredient']->fresh()->stock_current);
        $this->assertSame(0, \App\Models\OrderItem::query()->find($floor['item_id'])->started_qty);
    }

    public function test_stock_waste_deducts_and_preparation_waste_does_not(): void
    {
        $floor = $this->sentPreparedDish(1, 0.2, 5);
        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start')->assertOk();
        $this->assertEquals(4.8, (float) $floor['ingredient']->fresh()->stock_current);

        $reason = WasteReasonModel::factory()->create(['name' => 'Deterioro', 'code' => 'DETERIORO', 'requires_note' => false]);
        $stockWaste = $this->postJson('/api/inventory/wastes', [
            'origin' => 'STOCK',
            'ingredient_id' => $floor['ingredient']->id,
            'quantity' => 0.2,
            'waste_reason_id' => $reason->id,
            'notes' => 'Pieza dañada',
            'idempotency_key' => 'waste-stock-1',
        ])->assertCreated()->json('data');

        $this->assertTrue($stockWaste['affects_stock']);
        $this->assertEquals(4.6, (float) $floor['ingredient']->fresh()->stock_current);
        $this->assertSame(2, InventoryMovement::query()->count());

        $this->postJson('/api/inventory/wastes', [
            'origin' => 'STOCK',
            'ingredient_id' => $floor['ingredient']->id,
            'quantity' => 0.2,
            'waste_reason_id' => $reason->id,
            'notes' => 'Pieza dañada',
            'idempotency_key' => 'waste-stock-1',
        ])->assertSuccessful();
        $this->assertEquals(4.6, (float) $floor['ingredient']->fresh()->stock_current);
        $this->assertSame(1, Waste::query()->count());

        $sourceId = InventoryMovement::query()->where('reason', InventoryMovementReason::Consumption)->value('id');
        $prepReason = WasteReasonModel::factory()->create(['name' => 'Error de preparación', 'code' => 'ERROR_PREPARACION']);
        $prepWaste = $this->postJson('/api/inventory/wastes', [
            'origin' => 'PREPARATION',
            'source_movement_id' => $sourceId,
            'quantity' => 0.2,
            'waste_reason_id' => $prepReason->id,
            'notes' => 'Se quemó',
            'idempotency_key' => 'waste-prep-1',
        ])->assertCreated()->json('data');

        $this->assertFalse($prepWaste['affects_stock']);
        $this->assertEquals(4.6, (float) $floor['ingredient']->fresh()->stock_current);
        $this->assertSame(2, InventoryMovement::query()->count());

        $this->postJson('/api/inventory/wastes', [
            'origin' => 'PREPARATION',
            'source_movement_id' => $sourceId,
            'quantity' => 0.2,
            'waste_reason_id' => $prepReason->id,
            'notes' => 'otra vez',
            'idempotency_key' => 'waste-prep-2',
        ])->assertStatus(409);
    }

    public function test_reverse_restores_stock(): void
    {
        $floor = $this->sentPreparedDish(1, 0.2, 5);
        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start')->assertOk();
        $movementId = InventoryMovement::query()->value('id');

        $this->postJson('/api/inventory/movements/'.$movementId.'/reverse', [
            'notes' => 'Error de captura',
            'idempotency_key' => 'rev-1',
        ])->assertOk();

        $this->assertEquals(5, (float) $floor['ingredient']->fresh()->stock_current);
        $this->assertSame(2, InventoryMovement::query()->count());
    }

    public function test_kardex_opening_balance_ignores_current_page(): void
    {
        $floor = $this->sentPreparedDish(3, 0.2, 10);
        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start', ['quantity' => 1, 'idempotency_key' => 'a'])->assertOk();
        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start', ['quantity' => 1, 'idempotency_key' => 'b'])->assertOk();
        $this->postJson('/api/kitchen/items/'.$floor['item_id'].'/start', ['quantity' => 1, 'idempotency_key' => 'c'])->assertOk();

        $from = now()->toDateString();
        $page = $this->getJson('/api/inventory/kardex?ingredient_id='.$floor['ingredient']->id.'&from='.$from.'&page=1&page_size=1')
            ->assertOk()
            ->json('data');

        $this->assertSame(3, $page['total']);
        $this->assertCount(1, $page['items']);
        $this->assertEquals(10, $page['opening_balance']['quantity']);
    }
}
