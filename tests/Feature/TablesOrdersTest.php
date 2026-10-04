<?php

namespace Tests\Feature;

use App\Enums\OrderItemStatus;
use App\Models\Allergen;
use App\Models\CancellationReason;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Table;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TablesOrdersTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $permissions
     */
    private function userWithPermissions(array $permissions): User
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

        return $user->fresh();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsOperator(array $permissions = [
        'mesas.ver',
        'mesas.sesion',
        'cuentas.gestionar',
        'comandas.crear',
        'comandas.modificar',
        'comandas.cancelar',
        'ventas.cobrar',
    ]): User
    {
        $user = $this->userWithPermissions($permissions);
        $this->withToken(Auth::guard('api')->login($user));

        return $user;
    }

    public function test_guest_cannot_list_tables(): void
    {
        $this->getJson('/api/tables')->assertUnauthorized();
    }

    public function test_user_without_permission_gets_403(): void
    {
        $this->actingAsOperator(['inventario.ver']);

        $this->getJson('/api/tables')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_it_lists_tables(): void
    {
        $this->actingAsOperator();
        Table::factory()->create(['number' => 'M-01', 'code' => 'M-01', 'name' => 'M-01']);

        $this->getJson('/api/tables')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Mesas obtenidas')
            ->assertJsonPath('data.0.code', 'M-01')
            ->assertJsonPath('data.0.status', 'AVAILABLE')
            ->assertJsonPath('data.0.pending_balance', 0);
    }

    public function test_missing_table_returns_404(): void
    {
        $this->actingAsOperator();

        $this->getJson('/api/tables/999')
            ->assertNotFound()
            ->assertJsonPath('message', 'La mesa no existe.');
    }

    public function test_it_opens_a_table_and_creates_general_account(): void
    {
        $this->actingAsOperator();
        $table = Table::factory()->create(['capacity' => 4]);
        $waiter = User::factory()->create(['name' => 'Juan Pérez']);

        $this->postJson('/api/tables/'.$table->id.'/open', [
            'diner_count' => 3,
            'waiter_id' => (string) $waiter->id,
            'waiter_name' => 'Juan Pérez',
        ])
            ->assertCreated()
            ->assertJsonPath('data.table.status', 'OCCUPIED')
            ->assertJsonPath('data.session.status', 'OPEN')
            ->assertJsonPath('data.session.diner_count', 3)
            ->assertJsonPath('data.accounts.0.name', 'Cuenta General')
            ->assertJsonPath('data.accounts.0.is_general', true);
    }

    public function test_it_cannot_open_an_occupied_table(): void
    {
        $this->actingAsOperator();
        $table = Table::factory()->create();
        $waiter = User::factory()->create();
        $payload = ['diner_count' => 2, 'waiter_id' => (string) $waiter->id];

        $this->postJson('/api/tables/'.$table->id.'/open', $payload)->assertCreated();
        $this->postJson('/api/tables/'.$table->id.'/open', $payload)
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_diner_count_over_capacity_returns_422(): void
    {
        $this->actingAsOperator();
        $table = Table::factory()->create(['capacity' => 2]);
        $waiter = User::factory()->create();

        $this->postJson('/api/tables/'.$table->id.'/open', [
            'diner_count' => 5,
            'waiter_id' => (string) $waiter->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['diner_count']]);
    }

    public function test_service_snapshot_for_free_table(): void
    {
        $this->actingAsOperator();
        $table = Table::factory()->create();

        $this->getJson('/api/tables/'.$table->id.'/service')
            ->assertOk()
            ->assertJsonPath('data.session', null)
            ->assertJsonPath('data.accounts', [])
            ->assertJsonPath('data.orders', []);
    }

    public function test_it_creates_an_extra_account(): void
    {
        $opened = $this->openTable();

        $this->postJson('/api/accounts', [
            'session_id' => $opened['session_id'],
            'name' => 'Pareja ventana',
            'diner_count' => 2,
            'assigned_diner_ids' => [],
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Pareja ventana')
            ->assertJsonPath('data.is_general', false)
            ->assertJsonPath('data.total', 0);
    }

    public function test_it_reuses_a_single_draft_per_session(): void
    {
        $opened = $this->openTable();

        $first = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session_id']])
            ->assertSuccessful()
            ->json('data.id');

        $second = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session_id']])
            ->assertSuccessful()
            ->json('data.id');

        $this->assertSame($first, $second);
    }

    public function test_a_command_can_override_delivery_without_changing_the_table_default(): void
    {
        $this->actingAsOperator([
            'mesas.ver',
            'mesas.sesion',
            'cuentas.gestionar',
            'comandas.crear',
            'comandas.modificar',
            'kds.ver',
            'kds.gestionar',
        ]);
        $table = Table::factory()->create(['capacity' => 4]);
        $waiter = User::factory()->create();
        $opened = $this->postJson('/api/tables/'.$table->id.'/open', [
            'diner_count' => 2,
            'waiter_id' => (string) $waiter->id,
            'service_mode' => 'COORDINATED',
        ])->assertCreated()->json('data');

        $catalog = $this->catalog();
        $orderId = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session']['id']])
            ->assertSuccessful()
            ->assertJsonPath('data.service_mode', null)
            ->json('data.id');

        $this->postJson('/api/orders/'.$orderId.'/items', [
            'account_id' => $opened['accounts'][0]['id'],
            'product_id' => (string) $catalog['product']->id,
            'quantity' => 1,
        ])->assertCreated();

        $this->patchJson('/api/orders/'.$orderId, ['service_mode' => 'AS_READY'])
            ->assertOk()
            ->assertJsonPath('data.service_mode', 'AS_READY');

        $sent = $this->postJson('/api/orders/'.$orderId.'/send', ['service_mode' => 'AS_READY'])
            ->assertOk();
        $this->assertSame('AS_READY', $sent->json('data.service_mode'));
        $this->assertSame('AS_READY', $sent->json('data.items.0.service_mode'));

        $this->getJson('/api/tables/'.$table->id.'/service')
            ->assertOk()
            ->assertJsonPath('data.session.service_mode', 'COORDINATED');

        $next = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session']['id']])
            ->assertSuccessful();
        $this->assertNotSame($orderId, $next->json('data.id'));
        $this->assertNull($next->json('data.service_mode'));

        $board = $this->getJson('/api/kitchen/board')->assertOk()->json('data.items');
        $this->assertSame('AS_READY', $board[0]['service_mode']);
    }

    public function test_draft_accepts_camel_case_session_id(): void
    {
        $opened = $this->openTable();

        $this->postJson('/api/orders/drafts', ['sessionId' => $opened['session_id']])
            ->assertSuccessful()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.session_id', $opened['session_id']);
    }

    public function test_kitchen_board_lists_sent_items_from_open_tables(): void
    {
        $this->actingAsOperator([
            'mesas.ver',
            'mesas.sesion',
            'cuentas.gestionar',
            'comandas.crear',
            'comandas.modificar',
            'kds.ver',
            'kds.gestionar',
        ]);
        $table = \App\Models\Table::factory()->create(['capacity' => 4]);
        $waiter = \App\Models\User::factory()->create();
        $opened = $this->postJson('/api/tables/'.$table->id.'/open', [
            'diner_count' => 2,
            'waiter_id' => (string) $waiter->id,
        ])->assertCreated()->json('data');

        $catalog = $this->catalog();
        $orderId = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session']['id']])->json('data.id');
        $this->postJson('/api/orders/'.$orderId.'/items', [
            'account_id' => $opened['accounts'][0]['id'],
            'product_id' => (string) $catalog['product']->id,
            'quantity' => 1,
        ])->assertCreated();
        $this->postJson('/api/orders/'.$orderId.'/send')->assertOk();

        $items = $this->getJson('/api/kitchen/board')
            ->assertOk()
            ->json('data.items');

        $this->assertNotEmpty($items);
        $this->assertSame('PENDING', $items[0]['status']);
        $this->assertSame($catalog['product']->name, $items[0]['product']['name']);

        $itemId = $items[0]['id'];
        $this->postJson('/api/kitchen/items/'.$itemId.'/start')
            ->assertOk()
            ->assertJsonPath('data.status', 'IN_PREPARATION');
    }

    public function test_catalog_fills_default_options_for_settings_modifier_groups(): void
    {
        $this->actingAsOperator(['comandas.crear']);
        $group = ModifierGroup::query()->create([
            'name' => 'Término de Cocción',
            'dish_modifier_name' => 'Término de Cocción',
            'is_active' => true,
        ]);
        $product = Product::factory()->create();
        $product->modifierGroups()->attach($group);

        $options = $this->getJson('/api/catalog/products')
            ->assertOk()
            ->json('data.modifier_groups.0.options');

        $this->assertNotEmpty($options);
        $this->assertContains('1/2', array_column($options, 'name'));
        $this->assertContains('3/4', array_column($options, 'name'));
    }

    public function test_it_adds_an_item_with_modifiers_and_allergy_warning(): void
    {
        $opened = $this->openTable();
        $catalog = $this->catalog();
        $draftId = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session_id']])->json('data.id');

        $this->postJson('/api/orders/'.$draftId.'/items', [
            'account_id' => $opened['account_id'],
            'product_id' => (string) $catalog['product']->id,
            'quantity' => 1,
            'modifiers' => [[
                'group_id' => (string) $catalog['group']->id,
                'group_name' => 'Término',
                'option_id' => (string) $catalog['modifier']->id,
                'option_name' => '3/4',
                'price_delta' => 0,
            ]],
            'allergen_ids' => [(string) $catalog['allergen']->id],
            'allergen_acknowledged' => true,
            'notes' => 'Sin picante',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'DRAFT')
            ->assertJsonPath('data.line_total', 38)
            ->assertJsonPath('data.allergen_warning', true)
            ->assertJsonPath('data.allergen_acknowledged', true);
    }

    public function test_it_sends_an_order_to_kitchen(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);

        $this->postJson('/api/orders/'.$orderId.'/send')
            ->assertOk()
            ->assertJsonPath('data.status', 'SENT')
            ->assertJsonPath('data.items.0.status', 'PENDING');
    }

    public function test_it_cannot_send_an_empty_draft(): void
    {
        $opened = $this->openTable();
        $orderId = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session_id']])->json('data.id');

        $this->postJson('/api/orders/'.$orderId.'/send')->assertStatus(409);
    }

    public function test_it_splits_by_products_without_duplicating_items(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $itemId = $this->postJson('/api/orders/'.$orderId.'/send')->json('data.items.0.id');

        $this->postJson('/api/accounts/'.$opened['account_id'].'/split', [
            'strategy' => 'BY_PRODUCTS',
            'targets' => [[
                'name' => 'Cuenta 2',
                'diner_count' => 1,
                'allocations' => [[
                    'order_item_id' => $itemId,
                    'quantity' => 1,
                    'amount' => 38,
                ]],
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.1.name', 'Cuenta 2');

        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_it_discards_a_subaccount_and_restores_its_products_to_the_general_account(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $itemId = $this->postJson('/api/orders/'.$orderId.'/send')->json('data.items.0.id');

        $accounts = $this->postJson('/api/accounts/'.$opened['account_id'].'/split', [
            'strategy' => 'BY_PRODUCTS',
            'targets' => [[
                'name' => 'Cuenta 2',
                'diner_count' => 1,
                'allocations' => [[
                    'order_item_id' => $itemId,
                    'quantity' => 1,
                    'amount' => 38,
                ]],
            ]],
        ])->assertOk()->json('data');

        $secondaryId = collect($accounts)->firstWhere('is_general', false)['id'];

        $this->deleteJson('/api/accounts/'.$secondaryId)
            ->assertOk()
            ->assertJsonPath('data.id', (string) $opened['account_id'])
            ->assertJsonPath('data.total', 38);

        $this->assertDatabaseMissing('accounts', ['id' => $secondaryId]);
        $this->assertDatabaseHas('account_item_allocations', [
            'account_id' => $opened['account_id'],
            'order_item_id' => $itemId,
            'amount' => 38,
        ]);
    }

    public function test_it_discards_an_empty_manually_created_account(): void
    {
        $opened = $this->openTable();
        $secondaryId = $this->postJson('/api/accounts', [
            'session_id' => $opened['session_id'],
            'name' => 'Cuenta sin uso',
            'diner_count' => 1,
        ])->assertCreated()->json('data.id');

        $this->deleteJson('/api/accounts/'.$secondaryId)->assertOk();

        $this->assertDatabaseMissing('accounts', ['id' => $secondaryId]);
    }

    public function test_it_splits_by_amount(): void
    {
        $opened = $this->openTable();
        $this->addDraftItem($opened, 38);
        $orderId = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session_id']])->json('data.id');
        $this->postJson('/api/orders/'.$orderId.'/send');

        $this->postJson('/api/accounts/'.$opened['account_id'].'/split', [
            'strategy' => 'BY_AMOUNT',
            'targets' => [['name' => 'Cuenta 2', 'diner_count' => 1, 'amount' => 20]],
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_it_splits_in_equal_parts(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $this->postJson('/api/orders/'.$orderId.'/send');

        $response = $this->postJson('/api/accounts/'.$opened['account_id'].'/split', [
            'strategy' => 'EQUAL_PARTS',
            'parts' => 3,
        ])->assertOk();

        $this->assertCount(3, $response->json('data'));
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_it_moves_an_item_between_accounts(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $itemId = $this->postJson('/api/orders/'.$orderId.'/send')->json('data.items.0.id');
        $targetId = $this->postJson('/api/accounts', [
            'session_id' => $opened['session_id'],
            'name' => 'Otra',
            'diner_count' => 1,
        ])->json('data.id');

        $this->postJson('/api/accounts/'.$targetId.'/items', [
            'order_item_id' => $itemId,
        ])
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_it_registers_partial_and_mixed_payments_then_completes(): void
    {
        Tax::factory()->create();
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $this->postJson('/api/orders/'.$orderId.'/send');

        $cash = PaymentMethod::factory()->create(['code' => 'CASH', 'allows_change' => true, 'requires_reference' => false]);
        $card = PaymentMethod::factory()->create(['code' => 'CARD', 'allows_change' => false, 'requires_reference' => true]);

        $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'lines' => [[
                'payment_method_id' => (string) $cash->id,
                'amount' => 10,
                'received_amount' => 10,
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.0.amount', 10);

        $service = $this->getJson('/api/tables/'.$opened['table_id'].'/service')->json('data.accounts.0');
        $this->assertSame('PARTIALLY_PAID', $service['status']);

        $pending = $service['pending_balance'];
        $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'lines' => [[
                'payment_method_id' => (string) $card->id,
                'amount' => $pending,
                'received_amount' => $pending,
                'reference' => 'AUTH-1',
            ]],
        ])->assertOk();

        $this->getJson('/api/tables/'.$opened['table_id'].'/service')
            ->assertJsonPath('data.accounts.0.status', 'PAID')
            ->assertJsonPath('data.accounts.0.pending_balance', 0);

        $this->getJson('/api/accounts/'.$opened['account_id'].'/receipt')
            ->assertOk()
            ->assertJsonPath('data.type', 'BOLETA')
            ->assertJsonPath('data.payments.0.method', 'Efectivo (Caja)')
            ->assertJsonPath('data.payments.1.method', 'Efectivo (Caja)');
    }

    public function test_it_prevents_paying_more_than_pending_balance(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $this->postJson('/api/orders/'.$orderId.'/send');
        $cash = PaymentMethod::factory()->create();

        $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'lines' => [[
                'payment_method_id' => (string) $cash->id,
                'amount' => 999,
                'received_amount' => 999,
            ]],
        ])->assertStatus(409);
    }

    public function test_it_cancels_a_sent_item(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $itemId = $this->postJson('/api/orders/'.$orderId.'/send')->json('data.items.0.id');
        $reason = CancellationReason::factory()->create();

        $this->postJson('/api/order-items/'.$itemId.'/cancel', [
            'reason_id' => (string) $reason->id,
            'note' => 'Error',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED');
    }

    public function test_it_serves_a_ready_item(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $itemId = $this->postJson('/api/orders/'.$orderId.'/send')->json('data.items.0.id');
        $this->actingAsOperator([
            'mesas.ver',
            'mesas.sesion',
            'cuentas.gestionar',
            'comandas.crear',
            'comandas.modificar',
            'kds.ver',
            'kds.gestionar',
        ]);
        $this->postJson('/api/kitchen/items/'.$itemId.'/start')->assertOk();
        $this->postJson('/api/kitchen/items/'.$itemId.'/ready')->assertOk();
        $this->postJson('/api/kitchen/items/'.$itemId.'/release')->assertOk();

        $this->postJson('/api/order-items/'.$itemId.'/serve')
            ->assertOk()
            ->assertJsonPath('data.status', 'SERVED');
    }

    public function test_it_cannot_close_a_table_with_pending_balance(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $this->postJson('/api/orders/'.$orderId.'/send');

        $this->postJson('/api/tables/'.$opened['table_id'].'/close')
            ->assertStatus(409);
    }

    public function test_it_closes_a_table_when_balanced(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $this->postJson('/api/orders/'.$orderId.'/send');
        $cash = PaymentMethod::factory()->create();
        $pending = $this->getJson('/api/tables/'.$opened['table_id'].'/service')->json('data.accounts.0.pending_balance');
        $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'lines' => [[
                'payment_method_id' => (string) $cash->id,
                'amount' => $pending,
                'received_amount' => $pending,
            ]],
        ])->assertOk();

        $this->postJson('/api/tables/'.$opened['table_id'].'/close')
            ->assertOk()
            ->assertJsonPath('data.table.status', 'AVAILABLE')
            ->assertJsonPath('data.session.status', 'CLOSED');
    }

    public function test_it_registers_cash_with_change_without_overpaying_the_account(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened, 36);
        $this->postJson('/api/orders/'.$orderId.'/send');
        $cash = PaymentMethod::factory()->create(['code' => 'CASH', 'allows_change' => true]);
        $pending = $this->getJson('/api/tables/'.$opened['table_id'].'/service')->json('data.accounts.0.pending_balance');

        $response = $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'idempotency_key' => 'pay-cash-change',
            'lines' => [[
                'payment_method_id' => (string) $cash->id,
                'amount' => $pending,
                'received_amount' => 50,
            ]],
        ])->assertOk();

        $this->assertEquals($pending, $response->json('data.0.amount'));
        $this->assertEquals(50, $response->json('data.0.received_amount'));
        $this->assertEquals(round(50 - $pending, 2), $response->json('data.0.change_amount'));
        $this->assertNotEmpty($response->json('data.0.user_name'));

        $this->getJson('/api/tables/'.$opened['table_id'].'/service')
            ->assertJsonPath('data.accounts.0.status', 'PAID')
            ->assertJsonPath('data.accounts.0.pending_balance', 0)
            ->assertJsonPath('data.session.status', 'OPEN');
    }

    public function test_it_rejects_cash_received_below_applied_amount(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $this->postJson('/api/orders/'.$orderId.'/send');
        $cash = PaymentMethod::factory()->create(['allows_change' => true]);

        $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'lines' => [[
                'payment_method_id' => (string) $cash->id,
                'amount' => 20,
                'received_amount' => 10,
            ]],
        ])->assertStatus(409);
    }

    public function test_it_replays_the_same_payment_idempotency_key(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $this->postJson('/api/orders/'.$orderId.'/send');
        $cash = PaymentMethod::factory()->create();
        $pending = $this->getJson('/api/tables/'.$opened['table_id'].'/service')->json('data.accounts.0.pending_balance');
        $body = [
            'idempotency_key' => 'pay-once',
            'lines' => [[
                'payment_method_id' => (string) $cash->id,
                'amount' => $pending,
                'received_amount' => $pending,
            ]],
        ];

        $first = $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', $body)->assertOk()->json('data');
        $retry = $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', $body)->assertOk()->json('data');

        $this->assertSame($first[0]['id'], $retry[0]['id']);
        $this->assertCount(1, $this->getJson('/api/tables/'.$opened['table_id'].'/service')->json('data.payments'));
    }

    public function test_it_rejects_inactive_payment_methods(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened);
        $this->postJson('/api/orders/'.$orderId.'/send');
        $method = PaymentMethod::factory()->create(['is_active' => false]);
        $pending = $this->getJson('/api/tables/'.$opened['table_id'].'/service')->json('data.accounts.0.pending_balance');

        $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'lines' => [[
                'payment_method_id' => (string) $method->id,
                'amount' => $pending,
                'received_amount' => $pending,
            ]],
        ])->assertStatus(409);
    }

    public function test_user_without_charge_permission_cannot_register_payments(): void
    {
        $opened = $this->openTable();
        $this->actingAsOperator(['mesas.ver', 'mesas.sesion', 'cuentas.gestionar']);
        $cash = PaymentMethod::factory()->create();

        $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'lines' => [[
                'payment_method_id' => (string) $cash->id,
                'amount' => 10,
                'received_amount' => 10,
            ]],
        ])->assertForbidden();
    }

    /**
     * @return array{table_id: string, session_id: string, account_id: string}
     */
    private function openTable(): array
    {
        $this->actingAsOperator();
        $this->postJson('/api/cash-register/open', ['opening_amount' => 100])->assertCreated();
        $table = Table::factory()->create(['capacity' => 4]);
        $waiter = User::factory()->create();
        $response = $this->postJson('/api/tables/'.$table->id.'/open', [
            'diner_count' => 2,
            'waiter_id' => (string) $waiter->id,
        ])->assertCreated()->json('data');

        return [
            'table_id' => $response['table']['id'],
            'session_id' => $response['session']['id'],
            'account_id' => $response['accounts'][0]['id'],
        ];
    }

    /**
     * @return array{product: Product, group: ModifierGroup, modifier: Modifier, allergen: Allergen}
     */
    private function catalog(): array
    {
        $group = ModifierGroup::factory()->create();
        $modifier = Modifier::factory()->create(['modifier_group_id' => $group->id, 'name' => '3/4']);
        $allergen = Allergen::factory()->create();
        $product = Product::factory()->create(['price' => 38]);
        $product->modifierGroups()->attach($group);
        $product->allergens()->attach($allergen);
        Recipe::query()->create([
            'product_id' => $product->id,
            'yield_quantity' => 1,
            'is_active' => true,
        ]);

        return compact('product', 'group', 'modifier', 'allergen');
    }

    private function addDraftItem(array $opened, float $price = 38): string
    {
        $catalog = $this->catalog();
        $catalog['product']->update(['price' => $price]);
        $orderId = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session_id']])->json('data.id');
        $this->postJson('/api/orders/'.$orderId.'/items', [
            'account_id' => $opened['account_id'],
            'product_id' => (string) $catalog['product']->id,
            'quantity' => 1,
        ])->assertCreated();

        return $orderId;
    }
}
