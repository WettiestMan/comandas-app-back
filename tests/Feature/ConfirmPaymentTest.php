<?php

namespace Tests\Feature;

use App\Enums\SaleStatus;
use App\Enums\TableSessionStatus;
use App\Enums\TableStatus;
use App\Models\Allergen;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleSequence;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ConfirmPaymentTest extends TestCase
{
    use RefreshDatabase;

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
     * @return array{table_id: string, session_id: string, account_id: string, cash_session_id: string}
     */
    private function openTable(): array
    {
        $this->actingAsOperator();
        $cashSessionId = (string) $this->postJson('/api/cash-register/open', [
            'opening_amount' => 100,
        ])->assertCreated()->json('data.id');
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
            'cash_session_id' => $cashSessionId,
        ];
    }

    private function addDraftItem(array $opened, float $price = 42): string
    {
        $group = ModifierGroup::factory()->create();
        $modifier = Modifier::factory()->create(['modifier_group_id' => $group->id, 'name' => '3/4']);
        $allergen = Allergen::factory()->create();
        $product = Product::factory()->create(['price' => $price]);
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
            'quantity' => 1,
        ])->assertCreated();

        return $orderId;
    }

    /**
     * @return array{table_id: string, session_id: string, account_id: string, cash_session_id: string, cash: PaymentMethod, pending: float}
     */
    private function readyAccount(float $price = 42): array
    {
        $opened = $this->openTable();
        $orderId = $this->addDraftItem($opened, $price);
        $this->postJson('/api/orders/'.$orderId.'/send')->assertOk();
        $cash = PaymentMethod::factory()->create([
            'allows_change' => true,
            'requires_reference' => false,
        ]);
        $pending = (float) $this->getJson('/api/tables/'.$opened['table_id'].'/service')
            ->json('data.accounts.0.pending_balance');

        return [...$opened, 'cash' => $cash, 'pending' => $pending];
    }

    /**
     * @param  array{account_id: string, cash: PaymentMethod}  $ready
     */
    private function pay(array $ready, float $amount, ?float $received = null, ?string $key = null): TestResponse
    {
        $body = [
            'lines' => [[
                'payment_method_id' => (string) $ready['cash']->id,
                'amount' => $amount,
                'received_amount' => $received ?? $amount,
            ]],
        ];
        if ($key !== null) {
            $body['idempotency_key'] = $key;
        }

        return $this->postJson('/api/accounts/'.$ready['account_id'].'/payments', $body);
    }

    public function test_full_cash_payment_clears_balance_and_creates_one_sale(): void
    {
        $ready = $this->readyAccount(42);

        $this->assertSame(42.0, $ready['pending']);

        $this->pay($ready, 42, 42)
            ->assertOk()
            ->assertJsonPath('message', 'Pago registrado')
            ->assertJsonPath('data.0.amount', 42)
            ->assertJsonPath('data.0.received_amount', 42)
            ->assertJsonPath('data.0.change_amount', 0);

        $service = $this->getJson('/api/tables/'.$ready['table_id'].'/service')->json('data');
        $this->assertSame('PAID', $service['accounts'][0]['status']);
        $this->assertEquals(0, $service['accounts'][0]['pending_balance']);
        $this->assertEquals(42, $service['accounts'][0]['paid_amount']);
        $this->assertSame(TableSessionStatus::Open->value, $service['session']['status']);
        $this->assertSame(TableStatus::Occupied->value, $service['table']['status']);
        $this->assertCount(1, $service['payments']);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseHas('sales', [
            'account_id' => $ready['account_id'],
            'cash_session_id' => $ready['cash_session_id'],
            'sale_number' => 'V001-000001',
            'status' => SaleStatus::Closed->value,
            'total' => 42,
        ]);
        $this->assertSame(1, SaleSequence::query()->where('serie', 'V001')->value('current_number'));

        $this->getJson('/api/cash-register/sessions/'.$ready['cash_session_id'])
            ->assertOk()
            ->assertJsonPath('data.id', $ready['cash_session_id'])
            ->assertJsonCount(1, 'data.sales')
            ->assertJsonPath('data.sales.0.sale_number', 'V001-000001');
    }

    public function test_partial_payment_leaves_remaining_balance(): void
    {
        $ready = $this->readyAccount(42);

        $this->pay($ready, 20, 20)->assertOk();

        $service = $this->getJson('/api/tables/'.$ready['table_id'].'/service')->json('data.accounts.0');
        $this->assertSame('PARTIALLY_PAID', $service['status']);
        $this->assertEquals(22, $service['pending_balance']);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('sales', [
            'account_id' => $ready['account_id'],
            'status' => SaleStatus::Open->value,
        ]);
    }

    public function test_second_payment_completes_the_account(): void
    {
        $ready = $this->readyAccount(42);
        $this->pay($ready, 20, 20)->assertOk();
        $this->pay($ready, 22, 22)->assertOk();

        $service = $this->getJson('/api/tables/'.$ready['table_id'].'/service')->json('data.accounts.0');
        $this->assertSame('PAID', $service['status']);
        $this->assertEquals(0, $service['pending_balance']);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseHas('sales', [
            'account_id' => $ready['account_id'],
            'sale_number' => 'V001-000001',
            'status' => SaleStatus::Closed->value,
        ]);
    }

    public function test_amount_above_pending_balance_is_rejected_with_409(): void
    {
        $ready = $this->readyAccount(42);

        $this->pay($ready, 50, 50)
            ->assertStatus(409)
            ->assertJsonPath('message', 'El monto supera el saldo pendiente.');

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_already_paid_account_rejects_another_payment_with_409(): void
    {
        $ready = $this->readyAccount(42);
        $this->pay($ready, 42, 42)->assertOk();

        $this->pay($ready, 42, 42)
            ->assertStatus(409)
            ->assertJsonPath('message', 'La cuenta ya fue pagada.');

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_second_full_payment_with_different_key_is_rejected(): void
    {
        $ready = $this->readyAccount(42);
        $this->pay($ready, 42, 42, 'pay-a')->assertOk();
        $this->pay($ready, 42, 42, 'pay-b')
            ->assertStatus(409)
            ->assertJsonPath('message', 'La cuenta ya fue pagada.');

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_operations', 1);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_same_idempotency_key_replays_the_original_payment(): void
    {
        $ready = $this->readyAccount(42);
        $body = [
            'idempotency_key' => 'same-pay',
            'lines' => [[
                'payment_method_id' => (string) $ready['cash']->id,
                'amount' => 42,
                'received_amount' => 42,
            ]],
        ];

        $first = $this->postJson('/api/accounts/'.$ready['account_id'].'/payments', $body)->assertOk()->json('data');
        $retry = $this->postJson('/api/accounts/'.$ready['account_id'].'/payments', $body)->assertOk()->json('data');

        $this->assertSame($first[0]['id'], $retry[0]['id']);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_payment_request_id_is_accepted_as_idempotency_key(): void
    {
        $ready = $this->readyAccount(42);
        $body = [
            'payment_request_id' => 'uuid-pay-1',
            'lines' => [[
                'payment_method_id' => (string) $ready['cash']->id,
                'amount' => 42,
                'received_amount' => 42,
            ]],
        ];

        $this->postJson('/api/accounts/'.$ready['account_id'].'/payments', $body)->assertOk();
        $this->postJson('/api/accounts/'.$ready['account_id'].'/payments', $body)->assertOk();

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payment_operations', ['idempotency_key' => 'uuid-pay-1']);
    }

    public function test_exception_after_creating_payment_rolls_back_the_transaction(): void
    {
        $ready = $this->readyAccount(42);
        $accountId = (string) $ready['account_id'];
        Log::spy();

        Payment::created(function (): void {
            throw new \RuntimeException('simulated failure after payment');
        });

        $this->pay($ready, 42, 42)
            ->assertStatus(500)
            ->assertJsonPath('message', 'No fue posible registrar el pago. Ningún cobro fue confirmado.');

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payment_operations', 0);
        $this->assertDatabaseHas('sale_sequences', [
            'serie' => 'V001',
            'current_number' => 0,
        ]);
        Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context) use ($accountId): bool {
            return $message === 'Payment confirmation failed'
                && (string) $context['account_id'] === $accountId
                && $context['exception'] === 'simulated failure after payment';
        })->once();
    }

    public function test_payment_queries_never_use_count_for_update_on_sales(): void
    {
        $ready = $this->readyAccount(42);
        $offending = [];

        DB::listen(function ($query) use (&$offending): void {
            $sql = strtolower($query->sql);
            if (
                str_contains($sql, 'count(')
                && str_contains($sql, 'for update')
                && str_contains($sql, 'sales')
            ) {
                $offending[] = $query->sql;
            }
        });

        $this->pay($ready, 42, 42)->assertOk();

        $this->assertSame([], $offending);
        $this->assertFalse(
            str_contains(file_get_contents((string) app_path('Services/AccountService.php')), 'lockForUpdate()->count()'),
        );
        $this->assertFalse(
            str_contains(file_get_contents((string) app_path('Services/SaleService.php')), 'lockForUpdate()->count()'),
        );
    }

    public function test_sale_correlative_uses_sequence_row_not_sales_count(): void
    {
        $first = $this->readyAccount(42);
        $this->pay($first, 42, 42)->assertOk();

        $second = $this->readyAccount(42);
        $this->pay($second, 42, 42)->assertOk();

        $this->assertEqualsCanonicalizing(
            ['V001-000001', 'V001-000002'],
            Sale::query()->orderBy('id')->pluck('sale_number')->all(),
        );
        $this->assertSame(2, SaleSequence::query()->where('serie', 'V001')->value('current_number'));
        $this->assertSame(2, Sale::query()->count());
    }
}
