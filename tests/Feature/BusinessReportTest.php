<?php

namespace Tests\Feature;

use App\Enums\SaleStatus;
use App\Enums\WasteReason;
use App\Models\Allergen;
use App\Models\Ingredient;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Restaurant;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Models\Waste;
use App\Models\WasteReasonModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class BusinessReportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsReporter(array $permissions = [
        'mesas.ver',
        'mesas.sesion',
        'cuentas.gestionar',
        'comandas.crear',
        'comandas.modificar',
        'kds.gestionar',
        'ventas.cobrar',
        'reportes.ver',
    ]): User
    {
        if (Restaurant::query()->doesntExist()) {
            Restaurant::factory()->create(['timezone' => 'America/Lima']);
        }
        $user = User::factory()->create();
        $role = Role::query()->create([
            'name' => 'Reporter '.$user->id,
            'slug' => 'reporter-'.$user->id,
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
     * @return array{table_id: string, session_id: string, account_id: string, cash: PaymentMethod, pending: float, order_id: string}
     */
    private function paidAccount(float $price = 42, ?PaymentMethod $method = null): array
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened, $price);
        $this->postJson('/api/orders/'.$orderId.'/send')->assertOk();
        $cash = $method ?? PaymentMethod::factory()->create([
            'allows_change' => true,
            'requires_reference' => false,
        ]);
        $pending = (float) $this->getJson('/api/tables/'.$opened['table_id'].'/service')
            ->json('data.accounts.0.pending_balance');
        $ready = [...$opened, 'cash' => $cash, 'pending' => $pending, 'order_id' => $orderId];
        $this->pay($ready, $pending, $pending + 10)->assertOk();

        return $ready;
    }

    /**
     * @return array{table_id: string, session_id: string, account_id: string}
     */
    private function openTable(): array
    {
        $this->actingAsReporter();
        $this->postJson('/api/cash-register/open', ['opening_amount' => 100])->assertCreated();
        $table = \App\Models\Table::factory()->create(['capacity' => 4]);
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

    private function addDraftItem(array $opened, float $price = 42, int $quantity = 1): string
    {
        $group = ModifierGroup::factory()->create();
        Modifier::factory()->create(['modifier_group_id' => $group->id]);
        $allergen = Allergen::factory()->create();
        $product = Product::factory()->create(['price' => $price, 'name' => 'Lomo Saltado']);
        $product->modifierGroups()->attach($group);
        $product->allergens()->attach($allergen);
        Recipe::query()->create([
            'product_id' => $product->id,
            'yield_quantity' => 1,
            'is_active' => true,
        ]);

        $orderId = $this->postJson('/api/orders/drafts', ['session_id' => $opened['session_id']])->json('data.id');
        $this->postJson('/api/orders/'.$orderId.'/items', [
            'account_id' => $opened['account_id'],
            'product_id' => (string) $product->id,
            'quantity' => $quantity,
        ])->assertCreated();

        return $orderId;
    }

    /**
     * @param  array{account_id: string, cash: PaymentMethod}  $ready
     */
    private function pay(array $ready, float $amount, ?float $received = null, ?PaymentMethod $method = null)
    {
        return $this->postJson('/api/accounts/'.$ready['account_id'].'/payments', [
            'lines' => [[
                'payment_method_id' => (string) ($method ?? $ready['cash'])->id,
                'amount' => $amount,
                'received_amount' => $received ?? $amount,
            ]],
        ]);
    }

    public function test_reports_require_permission(): void
    {
        $this->actingAsReporter(['mesas.ver']);
        $this->getJson('/api/reports/overview')->assertForbidden();
    }

    public function test_overview_uses_applied_amount_and_does_not_count_change(): void
    {
        $this->paidAccount(42);
        $data = $this->getJson('/api/reports/overview?preset=today')->assertOk()->json('data');

        $this->assertEquals(42, $data['kpis']['sales']['value']);
        $this->assertEquals(42, $data['kpis']['collected']['value']);
        $this->assertEquals(0, $data['kpis']['balance']['value']);
        $this->assertEquals(42, $data['kpis']['ticket']['value']);
        $this->assertSame(1, $data['kpis']['ticket']['attendances']);
        $this->assertEquals(42, array_sum(array_column($data['series'], 'amount')));
        $this->assertEquals(42, $data['payments']['total']);
        $this->assertSame('Lomo Saltado', $data['products']['items'][0]['name']);
        $this->assertEquals(1, $data['products']['items'][0]['quantity']);
    }

    public function test_partial_payment_keeps_balance_on_the_same_sales(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened, 42);
        $this->postJson('/api/orders/'.$orderId.'/send')->assertOk();
        $cash = PaymentMethod::factory()->create(['allows_change' => true, 'requires_reference' => false]);
        $this->pay(['account_id' => $opened['account_id'], 'cash' => $cash], 20, 20)->assertOk();

        $data = $this->getJson('/api/reports/overview?preset=today')->assertOk()->json('data');
        $this->assertEquals(42, $data['kpis']['sales']['value']);
        $this->assertEquals(20, $data['kpis']['collected']['value']);
        $this->assertEquals(22, $data['kpis']['balance']['value']);
        $this->assertDatabaseHas('sales', ['account_id' => $opened['account_id'], 'status' => SaleStatus::Open->value]);
    }

    public function test_mixed_payment_splits_methods_using_applied_amount(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened, 50);
        $this->postJson('/api/orders/'.$orderId.'/send')->assertOk();
        $cash = PaymentMethod::factory()->create(['name' => 'Efectivo', 'allows_change' => true, 'requires_reference' => false]);
        $card = PaymentMethod::factory()->create(['name' => 'Tarjeta', 'allows_change' => false, 'requires_reference' => false, 'code' => 'CARD1']);
        $this->postJson('/api/accounts/'.$opened['account_id'].'/payments', [
            'lines' => [
                ['payment_method_id' => (string) $cash->id, 'amount' => 20, 'received_amount' => 50],
                ['payment_method_id' => (string) $card->id, 'amount' => 30],
            ],
        ])->assertOk();

        $data = $this->getJson('/api/reports/overview?preset=today')->assertOk()->json('data');
        $this->assertEquals(50, $data['payments']['total']);
        $names = array_column($data['payments']['methods'], 'name');
        $this->assertContains('Efectivo', $names);
        $this->assertContains('Tarjeta', $names);
        $cashRow = collect($data['payments']['methods'])->firstWhere('name', 'Efectivo');
        $this->assertEquals(20, $cashRow['amount']);
    }

    public function test_payment_received_today_for_an_older_sale_uses_received_scope(): void
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened, 40);
        $this->postJson('/api/orders/'.$orderId.'/send')->assertOk();
        $cash = PaymentMethod::factory()->create(['allows_change' => true, 'requires_reference' => false]);
        $this->pay(['account_id' => $opened['account_id'], 'cash' => $cash], 15, 15)->assertOk();
        $sale = Sale::query()->where('account_id', $opened['account_id'])->firstOrFail();
        $sale->created_at = now()->subDay();
        $sale->save();
        \App\Models\Payment::query()->where('account_id', $opened['account_id'])->update([
            'created_at' => now()->subDay(),
        ]);

        $this->pay(['account_id' => $opened['account_id'], 'cash' => $cash], 25, 25)->assertOk();

        $selected = $this->getJson('/api/reports/overview?preset=today&payment_scope=selected_sales')->assertOk()->json('data');
        $received = $this->getJson('/api/reports/overview?preset=today&payment_scope=received_in_period')->assertOk()->json('data');

        $this->assertEquals(40, $selected['kpis']['sales']['value']);
        $this->assertEquals(40, $selected['payments']['total']);
        $this->assertEquals(25, $received['payments']['total']);
    }

    public function test_split_accounts_do_not_duplicate_ticket_attendance(): void
    {
        $opened = $this->openTable();
        $second = $this->postJson('/api/accounts', [
            'session_id' => $opened['session_id'],
            'name' => 'Cuenta 2',
            'diner_count' => 1,
        ])->assertCreated()->json('data');
        $orderA = $this->addDraftItem($opened, 20);
        $this->postJson('/api/orders/'.$orderA.'/send')->assertOk();
        $orderB = $this->addDraftItem(['session_id' => $opened['session_id'], 'account_id' => $second['id']], 22);
        $this->postJson('/api/orders/'.$orderB.'/send')->assertOk();
        $cash = PaymentMethod::factory()->create(['allows_change' => true, 'requires_reference' => false]);
        $this->pay(['account_id' => $opened['account_id'], 'cash' => $cash], 20, 20)->assertOk();
        $this->pay(['account_id' => $second['id'], 'cash' => $cash], 22, 22)->assertOk();

        $data = $this->getJson('/api/reports/overview?preset=today')->assertOk()->json('data');
        $this->assertEquals(42, $data['kpis']['sales']['value']);
        $this->assertSame(1, $data['kpis']['ticket']['attendances']);
        $this->assertEquals(42, $data['kpis']['ticket']['value']);
    }

    public function test_empty_period_returns_zero_sales_not_fake_numbers(): void
    {
        $this->actingAsReporter();
        $data = $this->getJson('/api/reports/overview?preset=yesterday')->assertOk()->json('data');
        $this->assertEquals(0, $data['kpis']['sales']['value']);
        $this->assertFalse($data['kitchen']['prep']['available']);
        $this->assertFalse($data['kpis']['ticket']['available']);
        $this->assertNull($data['kpis']['ticket']['value']);
    }

    public function test_kitchen_uses_lot_times_and_not_first_unit_for_all(): void
    {
        $ready = $this->paidAccount(42);
        $item = OrderItem::query()->where('order_id', $ready['order_id'])->firstOrFail();
        $item->quantity = 2;
        $item->started_qty = 2;
        $item->prepared_qty = 2;
        $item->released_qty = 2;
        $item->served_qty = 2;
        $item->started_at = now()->subMinutes(20);
        $item->ready_at = now()->subMinutes(5);
        $item->prepared_at = now()->subMinutes(5);
        $item->served_at = now()->subMinutes(1);
        $item->save();

        $now = now();
        \Illuminate\Support\Facades\DB::table('kitchen_operations')->insert([
            ['order_item_id' => $item->id, 'user_id' => null, 'type' => 'START', 'quantity' => 1, 'created_at' => $now->copy()->subMinutes(20), 'updated_at' => $now],
            ['order_item_id' => $item->id, 'user_id' => null, 'type' => 'PREPARE', 'quantity' => 1, 'created_at' => $now->copy()->subMinutes(10), 'updated_at' => $now],
            ['order_item_id' => $item->id, 'user_id' => null, 'type' => 'START', 'quantity' => 1, 'created_at' => $now->copy()->subMinutes(8), 'updated_at' => $now],
            ['order_item_id' => $item->id, 'user_id' => null, 'type' => 'PREPARE', 'quantity' => 1, 'created_at' => $now->copy()->subMinutes(6), 'updated_at' => $now],
        ]);

        $data = $this->getJson('/api/reports/overview?preset=today')->assertOk()->json('data');
        $this->assertTrue($data['kitchen']['prep']['available']);
        $this->assertEquals(6, $data['kitchen']['prep']['minutes']);
        $this->assertSame(2, $data['kitchen']['prep']['sample_quantity']);
    }

    public function test_wastes_are_valued_and_stock_block_is_current(): void
    {
        $this->actingAsReporter();
        $ingredient = Ingredient::factory()->create(['stock_current' => 0, 'stock_minimum' => 4, 'name' => 'Filete de corvina']);
        $reason = WasteReasonModel::factory()->create(['name' => 'Error de preparación']);
        Waste::query()->create([
            'code' => 'MER-0001',
            'origin' => 'STOCK',
            'affects_stock' => true,
            'ingredient_id' => $ingredient->id,
            'user_id' => User::factory()->create()->id,
            'quantity' => 1,
            'unit_id' => $ingredient->unit_id,
            'reason' => WasteReason::Damaged,
            'waste_reason_id' => $reason->id,
            'total_cost' => 60,
            'unit_cost' => 60,
        ]);

        $data = $this->getJson('/api/reports/overview?preset=today')->assertOk()->json('data');
        $this->assertEquals(60, $data['wastes']['amount']);
        $this->assertSame('Error de preparación', $data['wastes']['by_reason'][0]['name']);
        $this->assertTrue($data['stock']['current']);
        $this->assertSame('Filete de corvina', $data['stock']['items'][0]['name']);
        $this->assertSame('out', $data['stock']['items'][0]['level']);
    }

    public function test_export_protects_formulas_and_matches_filters(): void
    {
        $this->paidAccount(42);
        $csv = $this->get('/api/reports/export/overview?preset=today')->assertOk()->streamedContent();
        $this->assertStringContainsString('Ventas del período', $csv);
        $this->assertStringContainsString('42', $csv);

        Sale::query()->update(['sale_number' => '=CMD(1)']);
        $salesCsv = $this->get('/api/reports/export/sales?preset=today')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=CMD(1)", $salesCsv);
    }

    public function test_sales_detail_total_matches_overview(): void
    {
        $this->paidAccount(42);
        $overview = $this->getJson('/api/reports/overview?preset=today')->json('data.kpis.sales.value');
        $detail = $this->getJson('/api/reports/sales?preset=today')->json('data');
        $this->assertEquals($overview, $detail['total_amount']);
        $this->assertCount(1, $detail['items']);
    }

    public function test_paid_accounts_without_sale_are_included_in_the_period(): void
    {
        $this->paidAccount(42);
        $legacy = $this->paidAccount(80);
        $sale = Sale::query()->where('account_id', $legacy['account_id'])->firstOrFail();
        \App\Models\Payment::query()->where('sale_id', $sale->id)->update([
            'sale_id' => null,
            'created_at' => now()->subDays(2),
        ]);
        $sale->delete();
        \App\Models\Account::query()->where('id', $legacy['account_id'])->update([
            'closed_at' => now()->subDays(2),
        ]);

        $week = $this->getJson('/api/reports/overview?preset=last_7_days')->assertOk()->json('data');
        $this->assertEquals(122, $week['kpis']['sales']['value']);
        $this->assertGreaterThan(1, collect($week['series'])->where('amount', '>', 0)->count());
        $this->assertEquals(122, array_sum(array_column($week['series'], 'amount')));

        $today = $this->getJson('/api/reports/overview?preset=today')->assertOk()->json('data');
        $this->assertEquals(42, $today['kpis']['sales']['value']);
    }

    public function test_backfill_creates_sales_from_paid_accounts_without_comprobante(): void
    {
        $this->paidAccount(42);
        $legacy = $this->paidAccount(80);
        $sale = Sale::query()->where('account_id', $legacy['account_id'])->firstOrFail();
        \App\Models\Payment::query()->where('sale_id', $sale->id)->update([
            'sale_id' => null,
            'created_at' => now()->subDays(2),
        ]);
        $sale->delete();
        \App\Models\Account::query()->where('id', $legacy['account_id'])->update([
            'closed_at' => now()->subDays(2),
        ]);

        $created = app(\App\Services\SaleService::class)->backfillMissingFromPaidAccounts();
        $this->assertSame(1, $created);

        $backfilled = Sale::query()->where('account_id', $legacy['account_id'])->firstOrFail();
        $this->assertSame(80.0, (float) $backfilled->total);
        $this->assertSame(\App\Services\SaleService::BACKFILL_NOTE, $backfilled->notes);
        $this->assertNotNull($backfilled->closed_at);
        $this->assertTrue($backfilled->closed_at->lt(now()->subDay()));
        $this->assertDatabaseHas('payments', ['account_id' => $legacy['account_id'], 'sale_id' => $backfilled->id]);

        $week = $this->getJson('/api/reports/overview?preset=last_7_days')->assertOk()->json('data');
        $this->assertEquals(122, $week['kpis']['sales']['value']);
        $this->assertGreaterThan(1, collect($week['series'])->where('amount', '>', 0)->count());
    }
}
