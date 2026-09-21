<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Permission;
use App\Models\PreparationArea;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class KitchenFlowTest extends TestCase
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
     * @return array{table: Table, session_id: string, account_id: string, starter: Product, main: Product}
     */
    private function setupFloor(): array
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
        $table = Table::factory()->create(['capacity' => 6]);
        $waiter = User::factory()->create();
        $hot = PreparationArea::factory()->create(['name' => 'Cocina Caliente', 'slug' => 'cocina-caliente']);
        $cold = PreparationArea::factory()->create(['name' => 'Cocina Fría', 'slug' => 'cocina-fria']);
        $starterCat = Category::factory()->create(['name' => 'Entradas']);
        $mainCat = Category::factory()->create(['name' => 'Fondos']);
        $starter = Product::factory()->create([
            'name' => 'Causa',
            'category_id' => $starterCat->id,
            'preparation_area_id' => $cold->id,
            'price' => 20,
        ]);
        $main = Product::factory()->create([
            'name' => 'Lomo',
            'category_id' => $mainCat->id,
            'preparation_area_id' => $hot->id,
            'price' => 40,
        ]);
        foreach ([$starter, $main] as $product) {
            Recipe::query()->create([
                'product_id' => $product->id,
                'yield_quantity' => 1,
                'is_active' => true,
            ]);
        }
        $opened = $this->postJson('/api/tables/'.$table->id.'/open', [
            'diner_count' => 2,
            'waiter_id' => (string) $waiter->id,
            'service_mode' => 'COORDINATED',
        ])->assertCreated()->json('data');

        return [
            'table' => $table,
            'session_id' => $opened['session']['id'],
            'account_id' => $opened['accounts'][0]['id'],
            'starter' => $starter,
            'main' => $main,
        ];
    }

    private function sendItems(array $floor, array $lines, ?string $existingOrderId = null): array
    {
        $orderId = $existingOrderId ?? $this->postJson('/api/orders/drafts', ['session_id' => $floor['session_id']])->json('data.id');
        foreach ($lines as $line) {
            $this->postJson('/api/orders/'.$orderId.'/items', [
                'account_id' => $floor['account_id'],
                'product_id' => (string) $line['product']->id,
                'quantity' => $line['quantity'],
            ])->assertCreated();
        }
        $sent = $this->postJson('/api/orders/'.$orderId.'/send')->assertOk()->json('data');

        return $sent;
    }

    public function test_draft_does_not_appear_on_preparation_board(): void
    {
        $floor = $this->setupFloor();
        $orderId = $this->postJson('/api/orders/drafts', ['session_id' => $floor['session_id']])->json('data.id');
        $this->postJson('/api/orders/'.$orderId.'/items', [
            'account_id' => $floor['account_id'],
            'product_id' => (string) $floor['starter']->id,
            'quantity' => 1,
        ])->assertCreated();

        $items = $this->getJson('/api/kitchen/board')->assertOk()->json('data.items');
        $this->assertSame([], $items);
    }

    public function test_sent_order_appears_and_as_ready_auto_releases(): void
    {
        $floor = $this->setupFloor();
        $this->patchJson('/api/tables/'.$floor['table']->id.'/service-mode', ['service_mode' => 'AS_READY'])
            ->assertOk()
            ->assertJsonPath('data.service_mode', 'AS_READY');

        $sent = $this->sendItems($floor, [['product' => $floor['starter'], 'quantity' => 3]]);
        $itemId = $sent['items'][0]['id'];
        $this->assertSame('AS_READY', $sent['items'][0]['service_mode']);
        $this->assertSame(0, $sent['items'][0]['prepared_qty']);

        $this->postJson('/api/kitchen/items/'.$itemId.'/start')->assertOk();
        $ready = $this->postJson('/api/kitchen/items/'.$itemId.'/ready', [
            'quantity' => 2,
            'idempotency_key' => 'prep-2',
        ])->assertOk()->json('data');

        $this->assertSame(2, $ready['prepared_qty']);
        $this->assertSame(2, $ready['released_qty']);
        $this->assertSame(0, $ready['served_qty']);
        $this->assertSame(2, $ready['to_serve_qty']);
        $this->assertSame('IN_PREPARATION', $ready['status']);

        $pass = $this->getJson('/api/kitchen/pass')->assertOk()->json('data');
        $this->assertNotEmpty($pass['ready_to_serve']);
        $this->assertSame([], $pass['to_coordinate']);
    }

    public function test_partial_start_keeps_pending_and_preparing_units(): void
    {
        $floor = $this->setupFloor();
        $itemId = $this->sendItems($floor, [['product' => $floor['starter'], 'quantity' => 2]])['items'][0]['id'];

        $started = $this->postJson('/api/kitchen/items/'.$itemId.'/start', [
            'quantity' => 1,
            'idempotency_key' => 'start-1',
        ])->assertOk()->json('data');
        $this->assertSame(1, $started['started_qty']);
        $this->assertSame(1, $started['pending_qty']);
        $this->assertSame(1, $started['preparing_qty']);
        $this->assertSame(0, $started['prepared_qty']);

        $retry = $this->postJson('/api/kitchen/items/'.$itemId.'/start', [
            'quantity' => 1,
            'idempotency_key' => 'start-1',
        ])->assertOk()->json('data');
        $this->assertSame(1, $retry['started_qty']);

        $this->postJson('/api/kitchen/items/'.$itemId.'/ready', ['quantity' => 2])->assertStatus(409);

        $ready = $this->postJson('/api/kitchen/items/'.$itemId.'/ready', [
            'quantity' => 1,
            'idempotency_key' => 'ready-1',
        ])->assertOk()->json('data');
        $this->assertSame(1, $ready['prepared_qty']);
        $this->assertSame(1, $ready['pending_qty']);
        $this->assertSame(0, $ready['preparing_qty']);
        $this->assertSame(1, $ready['available_qty']);

        $board = $this->getJson('/api/kitchen/board')->assertOk()->json('data');
        $this->assertSame(1, $board['metrics']['pending']);
        $this->assertSame(0, $board['metrics']['preparing']);
        $this->assertSame(1, $board['metrics']['ready']);
    }

    public function test_coordinated_order_waits_for_every_station(): void
    {
        $floor = $this->setupFloor();
        $sent = $this->sendItems($floor, [
            ['product' => $floor['starter'], 'quantity' => 2],
            ['product' => $floor['main'], 'quantity' => 1],
        ]);
        $ids = collect($sent['items'])->keyBy('product_name');
        $starterId = $ids['Causa']['id'];
        $mainId = $ids['Lomo']['id'];

        $this->postJson('/api/kitchen/items/'.$starterId.'/start')->assertOk();
        $this->postJson('/api/kitchen/items/'.$starterId.'/ready')->assertOk();

        $pass = $this->getJson('/api/kitchen/pass')->assertOk()->json('data');
        $order = $pass['tables'][0]['orders'][0];
        $this->assertFalse($order['can_confirm_joint']);
        $this->assertSame(2, $order['prepared_qty']);
        $this->assertSame(3, $order['quantity']);
        $this->assertSame('En preparación', $order['status_label']);
        $this->postJson('/api/kitchen/items/'.$starterId.'/serve', ['quantity' => 1])->assertStatus(409);
        $this->postJson('/api/kitchen/orders/'.$sent['id'].'/serve')->assertStatus(409);

        $this->postJson('/api/kitchen/items/'.$mainId.'/start')->assertOk();
        $this->postJson('/api/kitchen/items/'.$mainId.'/ready')->assertOk();

        $ready = $this->getJson('/api/kitchen/pass')->assertOk()->json('data');
        $this->assertCount(1, $ready['to_coordinate']);
        $this->assertCount(2, $ready['to_coordinate'][0]['items']);
        $this->assertTrue($ready['tables'][0]['orders'][0]['can_confirm_joint']);
        $this->assertSame(3, $ready['tables'][0]['orders'][0]['joint_quantity']);

        $this->postJson('/api/kitchen/dispatch/serve', ['ids' => [$starterId]])->assertStatus(409);

        $served = $this->postJson('/api/kitchen/orders/'.$sent['id'].'/serve', [
            'idempotency_key' => 'joint-1',
        ])->assertOk()->json('data');
        $this->assertSame(3, collect($served)->sum('served_qty'));

        $retry = $this->postJson('/api/kitchen/orders/'.$sent['id'].'/serve', [
            'idempotency_key' => 'joint-1',
        ])->assertOk()->json('data');
        $this->assertSame(3, collect($retry)->sum('served_qty'));

        $after = $this->getJson('/api/kitchen/pass')->assertOk()->json('data');
        $this->assertSame([], $after['tables']);
        $this->assertNotEmpty($after['completed']);
        $this->assertSame(3, $after['completed'][0]['orders'][0]['served_qty']);
    }

    public function test_individual_pass_allows_partial_and_total_serve(): void
    {
        $floor = $this->setupFloor();
        $this->patchJson('/api/tables/'.$floor['table']->id.'/service-mode', ['service_mode' => 'AS_READY'])->assertOk();
        $first = $this->sendItems($floor, [['product' => $floor['main'], 'quantity' => 2]]);
        $second = $this->sendItems($floor, [['product' => $floor['starter'], 'quantity' => 1]]);
        $itemId = $first['items'][0]['id'];

        $this->postJson('/api/kitchen/items/'.$itemId.'/start', ['quantity' => 1])->assertOk();
        $this->postJson('/api/kitchen/items/'.$itemId.'/ready', ['quantity' => 1])->assertOk();

        $pass = $this->getJson('/api/kitchen/pass')->assertOk()->json('data');
        $this->assertCount(2, $pass['tables'][0]['orders']);
        $aji = collect($pass['tables'][0]['orders'])->firstWhere('order_id', (string) $first['id']);
        $this->assertSame('AS_READY', $aji['service_mode']);
        $this->assertSame(1, $aji['to_serve_qty']);
        $this->assertFalse($aji['can_confirm_joint']);

        $this->postJson('/api/kitchen/items/'.$itemId.'/serve', [
            'quantity' => 1,
            'idempotency_key' => 'ind-1',
        ])->assertOk();
        $this->postJson('/api/kitchen/items/'.$itemId.'/serve', [
            'quantity' => 1,
            'idempotency_key' => 'ind-1',
        ])->assertOk()->assertJsonPath('data.served_qty', 1);

        $after = $this->getJson('/api/kitchen/pass')->assertOk()->json('data');
        $aji = collect($after['tables'][0]['orders'])->firstWhere('order_id', (string) $first['id']);
        $this->assertSame(1, $aji['served_qty']);
        $this->assertSame(1, $aji['to_prepare_qty']);
        $this->assertSame('Entrega parcial', $aji['status_label']);
        $this->assertNotNull(collect($after['tables'][0]['orders'])->firstWhere('order_id', (string) $second['id']));

        $this->postJson('/api/kitchen/items/'.$itemId.'/start', ['quantity' => 1])->assertOk();
        $this->postJson('/api/kitchen/items/'.$itemId.'/ready', ['quantity' => 1])->assertOk();
        $this->postJson('/api/kitchen/items/'.$itemId.'/serve', ['quantity' => 1])->assertOk();

        $done = $this->getJson('/api/kitchen/pass')->assertOk()->json('data');
        $this->assertNull(collect($done['tables'][0]['orders'] ?? [])->firstWhere('order_id', (string) $first['id']));
        $this->assertTrue(collect($done['completed'])->contains(fn ($table) => collect($table['orders'])->contains('order_id', (string) $first['id'])));
    }

    public function test_partial_quantities_and_idempotent_retry(): void
    {
        $floor = $this->setupFloor();
        $this->patchJson('/api/tables/'.$floor['table']->id.'/service-mode', ['service_mode' => 'AS_READY'])->assertOk();
        $itemId = $this->sendItems($floor, [['product' => $floor['main'], 'quantity' => 3]])['items'][0]['id'];
        $this->postJson('/api/kitchen/items/'.$itemId.'/start')->assertOk();
        $this->postJson('/api/kitchen/items/'.$itemId.'/ready', ['quantity' => 2, 'idempotency_key' => 'r2'])->assertOk();
        $retry = $this->postJson('/api/kitchen/items/'.$itemId.'/ready', ['quantity' => 2, 'idempotency_key' => 'r2'])->assertOk()->json('data');
        $this->assertSame(2, $retry['prepared_qty']);

        $this->postJson('/api/order-items/'.$itemId.'/serve', ['quantity' => 2, 'idempotency_key' => 's2'])->assertOk();
        $again = $this->postJson('/api/order-items/'.$itemId.'/serve', ['quantity' => 2, 'idempotency_key' => 's2'])->assertOk()->json('data');
        $this->assertSame(2, $again['served_qty']);
        $this->assertSame(1, $again['to_prepare_qty']);

        $this->postJson('/api/order-items/'.$itemId.'/serve', ['quantity' => 1])->assertStatus(409);
    }

    public function test_second_batch_does_not_reopen_first(): void
    {
        $floor = $this->setupFloor();
        $first = $this->sendItems($floor, [['product' => $floor['main'], 'quantity' => 1]]);
        $firstId = $first['items'][0]['id'];
        $this->postJson('/api/kitchen/items/'.$firstId.'/start')->assertOk();
        $this->postJson('/api/kitchen/items/'.$firstId.'/ready')->assertOk();
        $this->postJson('/api/kitchen/items/'.$firstId.'/release')->assertOk();

        $second = $this->sendItems($floor, [['product' => $floor['main'], 'quantity' => 1]]);
        $this->assertNotSame($first['id'], $second['id']);

        $pass = $this->getJson('/api/kitchen/pass')->assertOk()->json('data');
        $readyOrders = collect($pass['ready_to_serve'])->pluck('order_id');
        $coordOrders = collect($pass['to_coordinate'])->pluck('order_id');
        $this->assertTrue($readyOrders->contains($first['id']));
        $this->assertFalse($coordOrders->contains($first['id']));
        $this->assertTrue($coordOrders->contains($second['id']));
    }

    public function test_split_account_does_not_duplicate_kitchen_items(): void
    {
        $floor = $this->setupFloor();
        $sent = $this->sendItems($floor, [['product' => $floor['starter'], 'quantity' => 1]]);
        $itemId = $sent['items'][0]['id'];
        $this->postJson('/api/kitchen/items/'.$itemId.'/start')->assertOk();

        $this->postJson('/api/accounts/'.$floor['account_id'].'/split', [
            'strategy' => 'BY_PRODUCTS',
            'targets' => [[
                'name' => 'Cuenta 2',
                'diner_count' => 1,
                'allocations' => [[
                    'order_item_id' => $itemId,
                    'quantity' => 1,
                    'amount' => 20,
                ]],
            ]],
        ])->assertOk();

        $board = $this->getJson('/api/kitchen/board')->assertOk()->json('data.items');
        $matches = collect($board)->where('id', $itemId);
        $this->assertCount(1, $matches);
        $this->assertSame('IN_PREPARATION', $matches->first()['status']);
    }

    public function test_waiter_indicator_and_forbidden_without_permission(): void
    {
        $floor = $this->setupFloor();
        $this->patchJson('/api/tables/'.$floor['table']->id.'/service-mode', ['service_mode' => 'AS_READY'])->assertOk();
        $itemId = $this->sendItems($floor, [['product' => $floor['starter'], 'quantity' => 2]])['items'][0]['id'];
        $this->postJson('/api/kitchen/items/'.$itemId.'/start')->assertOk();
        $this->postJson('/api/kitchen/items/'.$itemId.'/ready')->assertOk();

        $tables = $this->getJson('/api/tables')->assertOk()->json('data');
        $row = collect($tables)->firstWhere('id', (string) $floor['table']->id);
        $this->assertSame(2, $row['ready_to_serve_qty']);

        $this->actingAsOperator(['inventario.ver']);
        $this->getJson('/api/kitchen/board')->assertForbidden();
        $this->postJson('/api/kitchen/items/'.$itemId.'/serve')->assertForbidden();
        $this->getJson('/api/kitchen/events')->assertForbidden();
    }

    public function test_events_are_written_after_send(): void
    {
        $floor = $this->setupFloor();
        $this->sendItems($floor, [['product' => $floor['starter'], 'quantity' => 1]]);
        $events = $this->getJson('/api/kitchen/events?after_id=0')->assertOk()->json('data.events');
        $this->assertTrue(collect($events)->contains(fn ($event) => $event['type'] === 'ORDER_SENT'));
    }
}
