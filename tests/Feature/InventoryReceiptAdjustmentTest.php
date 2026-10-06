<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementReason;
use App\Enums\InventoryMovementType;
use App\Http\Requests\Inventory\InventoryMovementDateRules;
use App\Models\AdjustmentReason;
use App\Models\Ingredient;
use App\Models\IngredientCategory;
use App\Models\InventoryMovement;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryReceiptAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsOperator(array $permissions): User
    {
        $user = User::factory()->create(['name' => 'Eduardo']);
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
     * @return array{ingredient: Ingredient, supplier: Supplier, reason: AdjustmentReason, user: User}
     */
    private function catalog(array $permissions = ['inventario.ver', 'inventario.compras', 'inventario.ajustar'], float $stock = 20, float $cost = 4.5): array
    {
        $user = $this->actingAsOperator($permissions);
        $kg = Unit::query()->create(['name' => 'Kilogramo', 'abbreviation' => 'kg', 'type' => 'weight', 'conversion_factor' => 1]);
        $category = IngredientCategory::factory()->create(['name' => 'Abarrotes']);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Arroz extra',
            'code' => 'INS-ARROZ',
            'unit_id' => $kg->id,
            'ingredient_category_id' => $category->id,
            'stock_current' => $stock,
            'stock_minimum' => 5,
            'average_cost' => $cost,
        ]);
        $supplier = Supplier::query()->create(['name' => 'Distribuidora San Pedro', 'is_active' => true]);
        $reason = AdjustmentReason::query()->where('code', 'COUNT_DIFF')->firstOrFail();

        return compact('ingredient', 'supplier', 'reason', 'user');
    }

    /**
     * @return array<string, mixed>
     */
    private function receiptPayload(Ingredient $ingredient, Supplier $supplier, array $overrides = []): array
    {
        return array_merge([
            'occurred_on' => InventoryMovementDateRules::businessToday(),
            'ingredient_id' => $ingredient->id,
            'origin' => 'PURCHASE',
            'supplier_id' => $supplier->id,
            'document_reference' => 'GRT001-12280',
            'quantity' => 10,
            'unit_cost' => 4.5,
            'notes' => 'Recepción conforme',
            'idempotency_key' => 'receipt-1',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function adjustmentPayload(Ingredient $ingredient, AdjustmentReason $reason, array $overrides = []): array
    {
        return array_merge([
            'occurred_on' => InventoryMovementDateRules::businessToday(),
            'ingredient_id' => $ingredient->id,
            'expected_stock' => (float) $ingredient->stock_current,
            'counted_quantity' => 19.5,
            'adjustment_reason_id' => $reason->id,
            'document_reference' => 'INV-0009',
            'justification' => 'Diferencia verificada en pesaje',
            'idempotency_key' => 'adjust-1',
        ], $overrides);
    }

    public function test_receipt_increments_stock_and_updates_weighted_average(): void
    {
        $catalog = $this->catalog();

        $response = $this->postJson('/api/inventory/receipts', $this->receiptPayload($catalog['ingredient'], $catalog['supplier']))
            ->assertCreated()
            ->json('data');

        $catalog['ingredient']->refresh();
        $this->assertEquals(30, (float) $catalog['ingredient']->stock_current);
        $this->assertEqualsWithDelta(4.5, (float) $catalog['ingredient']->average_cost, 0.0001);
        $this->assertSame(InventoryMovementReason::Receipt, InventoryMovement::query()->first()->reason);
        $this->assertSame(InventoryMovementType::In, InventoryMovement::query()->first()->type);
        $this->assertEquals(20, $response['stock_before']);
        $this->assertEquals(30, $response['stock_after']);
        $this->assertEquals(10, $response['quantity']);
        $this->assertSame('Eduardo', $response['user_name']);
        $this->assertSame('Ingreso · GRT001-12280', $response['document']);

        $kardex = $this->getJson('/api/inventory/kardex?ingredient_id='.$catalog['ingredient']->id)->assertOk()->json('data');
        $this->assertCount(1, $kardex['items']);
        $this->assertSame('Ingreso', $kardex['items'][0]['reason_label']);
    }

    public function test_receipt_does_not_overwrite_average_cost_arbitrarily(): void
    {
        $catalog = $this->catalog(stock: 20, cost: 4.5);

        $this->postJson('/api/inventory/receipts', $this->receiptPayload($catalog['ingredient'], $catalog['supplier'], [
            'quantity' => 10,
            'unit_cost' => 6,
        ]))->assertCreated();

        $catalog['ingredient']->refresh();
        $this->assertEquals(30, (float) $catalog['ingredient']->stock_current);
        $this->assertEqualsWithDelta(5, (float) $catalog['ingredient']->average_cost, 0.0001);
    }

    public function test_receipt_retry_does_not_duplicate(): void
    {
        $catalog = $this->catalog();
        $payload = $this->receiptPayload($catalog['ingredient'], $catalog['supplier']);

        $this->postJson('/api/inventory/receipts', $payload)->assertCreated();
        $this->postJson('/api/inventory/receipts', $payload)->assertSuccessful();

        $this->assertSame(1, InventoryMovement::query()->count());
        $this->assertEquals(30, (float) $catalog['ingredient']->fresh()->stock_current);
    }

    public function test_positive_adjustment_increases_stock(): void
    {
        $catalog = $this->catalog();

        $response = $this->postJson('/api/inventory/adjustments', $this->adjustmentPayload($catalog['ingredient'], $catalog['reason'], [
            'counted_quantity' => 22,
        ]))->assertCreated()->json('data');

        $this->assertEquals(2, $response['quantity']);
        $this->assertEquals(22, $response['stock_after']);
        $this->assertEquals(22, (float) $catalog['ingredient']->fresh()->stock_current);
        $this->assertEqualsWithDelta(4.5, (float) $catalog['ingredient']->fresh()->average_cost, 0.0001);
        $this->assertSame(InventoryMovementReason::Adjustment, InventoryMovement::query()->first()->reason);
    }

    public function test_negative_adjustment_decreases_stock(): void
    {
        $catalog = $this->catalog();

        $response = $this->postJson('/api/inventory/adjustments', $this->adjustmentPayload($catalog['ingredient'], $catalog['reason']))
            ->assertCreated()
            ->json('data');

        $this->assertEquals(-0.5, $response['quantity']);
        $this->assertEquals(19.5, $response['stock_after']);
        $this->assertEquals(19.5, (float) $catalog['ingredient']->fresh()->stock_current);
    }

    public function test_zero_count_is_valid_adjustment(): void
    {
        $catalog = $this->catalog();

        $this->postJson('/api/inventory/adjustments', $this->adjustmentPayload($catalog['ingredient'], $catalog['reason'], [
            'counted_quantity' => 0,
        ]))->assertCreated();

        $this->assertEquals(0, (float) $catalog['ingredient']->fresh()->stock_current);
        $this->assertEquals(-20, (float) InventoryMovement::query()->value('quantity'));
    }

    public function test_zero_difference_does_not_create_movement(): void
    {
        $catalog = $this->catalog();

        $this->postJson('/api/inventory/adjustments', $this->adjustmentPayload($catalog['ingredient'], $catalog['reason'], [
            'counted_quantity' => 20,
        ]))->assertStatus(409)->assertJsonFragment([
            'message' => 'No se requiere ajuste: la cantidad contada coincide con el stock del sistema.',
        ]);

        $this->assertSame(0, InventoryMovement::query()->count());
        $this->assertEquals(20, (float) $catalog['ingredient']->fresh()->stock_current);
    }

    public function test_stale_expected_stock_blocks_adjustment(): void
    {
        $catalog = $this->catalog();
        $payload = $this->adjustmentPayload($catalog['ingredient'], $catalog['reason']);

        DB::table('ingredients')->where('id', $catalog['ingredient']->id)->update(['stock_current' => 18]);

        $this->postJson('/api/inventory/adjustments', $payload)
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'El stock cambió desde que se abrió el formulario. Stock actual: 18 kg. Revisa el conteo con el saldo actualizado.']);

        $this->assertSame(0, InventoryMovement::query()->count());
        $this->assertEquals(18, (float) $catalog['ingredient']->fresh()->stock_current);
    }

    public function test_adjustment_retry_does_not_duplicate(): void
    {
        $catalog = $this->catalog();
        $payload = $this->adjustmentPayload($catalog['ingredient'], $catalog['reason']);

        $this->postJson('/api/inventory/adjustments', $payload)->assertCreated();
        $this->postJson('/api/inventory/adjustments', $payload)->assertSuccessful();

        $this->assertSame(1, InventoryMovement::query()->count());
        $this->assertEquals(19.5, (float) $catalog['ingredient']->fresh()->stock_current);
    }

    public function test_failed_receipt_does_not_change_stock(): void
    {
        $catalog = $this->catalog();

        $this->postJson('/api/inventory/receipts', $this->receiptPayload($catalog['ingredient'], $catalog['supplier'], [
            'quantity' => 0,
        ]))->assertStatus(422);

        $this->assertSame(0, InventoryMovement::query()->count());
        $this->assertEquals(20, (float) $catalog['ingredient']->fresh()->stock_current);
    }

    public function test_adjustment_rejects_negative_counted_quantity(): void
    {
        $catalog = $this->catalog();

        $this->postJson('/api/inventory/adjustments', $this->adjustmentPayload($catalog['ingredient'], $catalog['reason'], [
            'counted_quantity' => -1,
        ]))->assertStatus(422)->assertJsonValidationErrors(['counted_quantity']);

        $this->assertSame(0, InventoryMovement::query()->count());
        $this->assertEquals(20, (float) $catalog['ingredient']->fresh()->stock_current);
    }

    public function test_users_without_permission_cannot_register_movements(): void
    {
        $catalog = $this->catalog(['inventario.ver']);

        $this->postJson('/api/inventory/receipts', $this->receiptPayload($catalog['ingredient'], $catalog['supplier']))
            ->assertForbidden();
        $this->postJson('/api/inventory/adjustments', $this->adjustmentPayload($catalog['ingredient'], $catalog['reason']))
            ->assertForbidden();

        $this->assertSame(0, InventoryMovement::query()->count());
    }

    public function test_past_date_is_rejected(): void
    {
        $catalog = $this->catalog();

        $this->postJson('/api/inventory/receipts', $this->receiptPayload($catalog['ingredient'], $catalog['supplier'], [
            'occurred_on' => now('America/Lima')->subDay()->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors(['occurred_on']);
    }

    public function test_confirmed_movements_have_no_update_or_delete_routes(): void
    {
        $catalog = $this->catalog();
        $id = $this->postJson('/api/inventory/receipts', $this->receiptPayload($catalog['ingredient'], $catalog['supplier']))
            ->assertCreated()
            ->json('data.id');

        $this->putJson('/api/inventory/receipts/'.$id, [])->assertNotFound();
        $this->deleteJson('/api/inventory/movements/'.$id)->assertNotFound();
    }
}
