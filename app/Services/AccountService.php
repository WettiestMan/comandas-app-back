<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\OrderItemStatus;
use App\Enums\SaleStatus;
use App\Enums\SplitStrategy;
use App\Enums\TableSessionStatus;
use App\Enums\TableStatus;
use App\Events\AccountPaid;
use App\Exceptions\BusinessConflictException;
use App\Models\Account;
use App\Models\AccountItemAllocation;
use App\Models\CashSession;
use App\Models\Diner;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentOperation;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Setting;
use App\Models\TableSession;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class AccountService
{
    public function __construct(
        private BillingService $billing,
        private CashRegisterService $cashRegister,
        private SaleService $sales,
    ) {}

    /**
     * @param  array{session_id: int|string, name: string, diner_count: int, assigned_diner_ids?: array<int, int|string>}  $payload
     */
    public function create(array $payload): Account
    {
        return DB::transaction(function () use ($payload) {
            $session = TableSession::query()->whereKey($payload['session_id'])->lockForUpdate()->first();
            if ($session === null) {
                throw new NotFoundHttpException('La sesión no existe.');
            }

            $account = Account::query()->create([
                'table_session_id' => $session->id,
                'label' => $payload['name'],
                'name' => $payload['name'],
                'diner_count' => (int) $payload['diner_count'],
                'is_general' => false,
                'status' => AccountStatus::Open,
                'opened_at' => now(),
            ]);

            $dinerIds = collect($payload['assigned_diner_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter();
            if ($dinerIds->isNotEmpty()) {
                $valid = Diner::query()
                    ->where('table_session_id', $session->id)
                    ->whereIn('id', $dinerIds)
                    ->pluck('id');
                $account->assignedDiners()->sync($valid);
            }

            return $account->fresh(['session', 'assignedDiners', 'allocations.orderItem', 'payments']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return Collection<int, Account>
     */
    public function split(Account $source, array $payload): Collection
    {
        return DB::transaction(function () use ($source, $payload) {
            $source = Account::query()->whereKey($source->id)->lockForUpdate()->firstOrFail();
            $this->assertSplittable($source);

            $strategy = SplitStrategy::from($payload['strategy']);

            match ($strategy) {
                SplitStrategy::ByProducts => $this->splitByProducts($source, $payload['targets'] ?? []),
                SplitStrategy::ByAmount => $this->splitByAmount($source, $payload['targets'] ?? []),
                SplitStrategy::EqualParts => $this->splitEqualParts($source, (int) ($payload['parts'] ?? 0)),
            };

            $accounts = Account::query()
                ->where('table_session_id', $source->table_session_id)
                ->orderBy('id')
                ->get();

            foreach ($accounts as $account) {
                $this->billing->refreshStatus($account);
            }

            return $accounts->fresh(['session', 'assignedDiners', 'allocations.orderItem', 'payments']);
        });
    }

    public function discard(Account $account): Account
    {
        return DB::transaction(function () use ($account) {
            $account = Account::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            if ($account->is_general) {
                throw new BusinessConflictException('La cuenta general no se puede descartar.');
            }
            if (in_array($account->status, [AccountStatus::Paid, AccountStatus::Cancelled], true)) {
                throw new BusinessConflictException('No se puede descartar una cuenta pagada o cancelada.');
            }
            if ($account->payments()->exists() || $account->sale()->exists()) {
                throw new BusinessConflictException('No se puede descartar una cuenta que ya tiene pagos o comprobante.');
            }

            $destination = Account::query()
                ->where('table_session_id', $account->table_session_id)
                ->where('is_general', true)
                ->where('id', '!=', $account->id)
                ->lockForUpdate()
                ->first();

            if ($destination === null) {
                throw new BusinessConflictException('No existe una cuenta general para recuperar los productos.');
            }

            $allocations = $account->allocations()->lockForUpdate()->get();
            foreach ($allocations as $allocation) {
                $existing = AccountItemAllocation::query()
                    ->where('account_id', $destination->id)
                    ->where('order_item_id', $allocation->order_item_id)
                    ->lockForUpdate()
                    ->first();

                if ($existing === null) {
                    $allocation->update(['account_id' => $destination->id]);

                    continue;
                }

                $existing->update([
                    'quantity' => round((float) $existing->quantity + (float) $allocation->quantity, 4),
                    'amount' => Money::add((float) $existing->amount, (float) $allocation->amount),
                ]);
                $allocation->delete();
            }

            $destination->assignedDiners()->syncWithoutDetaching($account->assignedDiners()->pluck('diners.id'));
            $account->assignedDiners()->detach();
            $account->delete();

            $this->billing->refreshStatus($destination);

            return $destination->fresh(['session', 'assignedDiners', 'allocations.orderItem', 'payments']);
        });
    }

    public function moveItem(Account $destination, int|string $orderItemId): void
    {
        DB::transaction(function () use ($destination, $orderItemId) {
            $destination = Account::query()->whereKey($destination->id)->lockForUpdate()->firstOrFail();
            if (in_array($destination->status, [AccountStatus::Paid, AccountStatus::Cancelled], true)) {
                throw new BusinessConflictException('No se puede mover un producto a una cuenta pagada o cancelada.');
            }

            $item = OrderItem::query()->whereKey($orderItemId)->lockForUpdate()->first();
            if ($item === null) {
                throw new NotFoundHttpException('El producto no existe.');
            }
            if ($item->status === OrderItemStatus::Cancelled) {
                throw new BusinessConflictException('No se puede mover un producto cancelado.');
            }

            $allocations = AccountItemAllocation::query()
                ->where('order_item_id', $item->id)
                ->lockForUpdate()
                ->get();

            if ($allocations->isEmpty()) {
                throw new BusinessConflictException('El producto no tiene asignación financiera.');
            }

            $accountIds = $allocations->pluck('account_id')->unique();
            $quantity = (float) $allocations->sum('quantity');
            $amount = (float) $allocations->sum('amount');
            $allocations->each->delete();

            AccountItemAllocation::query()->create([
                'account_id' => $destination->id,
                'order_item_id' => $item->id,
                'quantity' => $quantity,
                'amount' => Money::round($amount),
            ]);

            foreach ($accountIds->push($destination->id)->unique() as $accountId) {
                $account = Account::query()->find($accountId);
                if ($account) {
                    $this->billing->refreshStatus($account);
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function preBill(Account $account): array
    {
        return DB::transaction(function () use ($account) {
            $account = Account::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $account->load(['session.table', 'allocations.orderItem.modifiers']);
            $totals = $this->billing->totalsFor($account);
            $settings = $this->billing->taxSettings();

            $items = $account->allocations
                ->filter(fn ($allocation) => $allocation->orderItem && $allocation->orderItem->status !== OrderItemStatus::Cancelled)
                ->map(function ($allocation) {
                    $item = $allocation->orderItem;

                    return [
                        'order_item_id' => (string) $item->id,
                        'name' => $item->product_name,
                        'quantity' => (float) $allocation->quantity,
                        'unit_price' => (float) $item->unit_price,
                        'line_total' => (float) $allocation->amount,
                        'modifiers' => $item->modifiers->pluck('modifier_name')->values(),
                    ];
                })
                ->values();

            $table = $account->session->table;
            if ($totals['pending_balance'] > 0 && $table && $table->status === TableStatus::Occupied) {
                $table->status = TableStatus::PaymentPending;
                $table->save();
            }

            return [
                'account_id' => (string) $account->id,
                'account_name' => $account->displayName(),
                'table_code' => $table?->displayCode(),
                'diner_count' => (int) $account->diner_count,
                'items' => $items,
                'subtotal' => $totals['subtotal'],
                'tax_percent' => $settings['tax_percent'],
                'tax_amount' => $totals['tax_amount'],
                'include_tax_in_prices' => $settings['include_tax_in_prices'],
                'service_charge_percent' => $settings['service_charge_percent'],
                'service_charge' => $totals['service_charge'],
                'total' => $totals['total'],
                'paid_amount' => $totals['paid_amount'],
                'pending_balance' => $totals['pending_balance'],
                'generated_at' => now()->timezone('America/Lima')->toIso8601String(),
            ];
        });
    }

    /**
     * @param  array{lines: array<int, array<string, mixed>>, idempotency_key?: string|null, payment_request_id?: string|null}  $payload
     * @return Collection<int, Payment>
     */
    public function registerPayments(Account $account, array $payload): Collection
    {
        $account->loadMissing('session');
        $accountId = $account->id;
        $tableId = $account->session?->table_id;
        $appliedAmount = collect($payload['lines'] ?? [])->sum(fn (array $line): float => (float) ($line['amount'] ?? 0));

        try {
            return DB::transaction(function () use ($account, $payload) {
                /** @var User $user */
                $user = auth('api')->user();
                $cashSession = $this->cashRegister->requireOpen($user);

                $account = Account::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                $key = $this->idempotencyKey($payload);
                if ($key !== '') {
                    $existing = PaymentOperation::query()
                        ->where('idempotency_key', $key)
                        ->lockForUpdate()
                        ->first();
                    if ($existing !== null) {
                        return $this->paymentsForOperation($existing);
                    }
                }

                $account->unsetRelation('payments');
                $account->load(['session', 'allocations.orderItem']);
                if ($account->session === null || $account->session->status !== TableSessionStatus::Open) {
                    throw new BusinessConflictException('La atención de la mesa no está abierta.');
                }
                if ($account->status === AccountStatus::Paid) {
                    throw new BusinessConflictException('La cuenta ya fue pagada.');
                }
                if ($account->status === AccountStatus::Cancelled) {
                    throw new BusinessConflictException('La cuenta no admite más pagos.');
                }

                $totals = $this->billing->totalsFor($account);
                $pending = $totals['pending_balance'];
                if ($pending <= 0) {
                    throw new BusinessConflictException('La cuenta ya fue pagada.');
                }

                $applied = 0.0;
                $prepared = [];
                foreach ($payload['lines'] as $line) {
                    $method = PaymentMethod::query()->where('is_active', true)->find($line['payment_method_id'] ?? null);
                    if ($method === null) {
                        throw new BusinessConflictException('El método de pago no es válido.');
                    }
                    if ($method->requires_reference && blank($line['reference'] ?? null)) {
                        throw new BusinessConflictException('El método de pago requiere una referencia.');
                    }

                    $amount = Money::round($line['amount']);
                    if ($amount <= 0) {
                        throw new BusinessConflictException('El monto de pago debe ser mayor a 0.');
                    }

                    $applied = Money::add($applied, $amount);
                    if ($applied - $pending > 0.001) {
                        throw new BusinessConflictException('El monto supera el saldo pendiente.');
                    }

                    $received = $amount;
                    $change = 0.0;
                    if ($method->allows_change) {
                        $received = Money::round($line['received_amount'] ?? $amount);
                        if ($received < $amount) {
                            throw new BusinessConflictException('El monto recibido no cubre el pago aplicado.');
                        }
                        $change = Money::subtract($received, $amount);
                    }

                    $prepared[] = [
                        'method' => $method,
                        'amount' => $amount,
                        'received' => $received,
                        'change' => $change,
                        'reference' => filled($line['reference'] ?? null) ? trim((string) $line['reference']) : null,
                    ];
                }

                $sale = $this->sales->syncForAccount($account, $totals, $cashSession);

                $operation = PaymentOperation::query()->create([
                    'idempotency_key' => $key !== '' ? $key : ('pay-'.str_replace('-', '', (string) str()->uuid())),
                    'account_id' => $account->id,
                    'user_id' => Auth::id(),
                    'applied_amount' => $applied,
                ]);

                foreach ($prepared as $item) {
                    Payment::query()->create([
                        'sale_id' => $sale->id,
                        'account_id' => $account->id,
                        'user_id' => Auth::id(),
                        'payment_operation_id' => $operation->id,
                        'payment_method_id' => $item['method']->id,
                        'method' => $item['method']->code,
                        'amount' => $item['amount'],
                        'received_amount' => $item['received'],
                        'change_amount' => $item['change'],
                        'reference' => $item['reference'],
                    ]);
                }

                $account = $this->billing->refreshStatus($account->fresh(['allocations.orderItem']));
                $this->sales->closeIfPaid($sale, $account);
                if ($account->status === AccountStatus::Paid) {
                    $this->issueReceipt($account, $user, $cashSession);
                    DB::afterCommit(fn () => AccountPaid::dispatch($account));
                }

                return $this->paymentsForOperation($operation);
            });
        } catch (BusinessConflictException $e) {
            throw $e;
        } catch (UniqueConstraintViolationException) {
            $key = $this->idempotencyKey($payload);
            if ($key !== '') {
                $existing = PaymentOperation::query()->where('idempotency_key', $key)->first();
                if ($existing !== null) {
                    return $this->paymentsForOperation($existing);
                }
            }

            $this->logPaymentFailure($accountId, $tableId, $appliedAmount, 'Unique constraint while confirming payment');

            throw new BusinessConflictException('No fue posible registrar el pago. Ningún cobro fue confirmado.', 500);
        } catch (Throwable $e) {
            $this->logPaymentFailure($accountId, $tableId, $appliedAmount, $e->getMessage());

            throw new BusinessConflictException('No fue posible registrar el pago. Ningún cobro fue confirmado.', 500);
        }
    }

    /**
     * @param  array{lines: array<int, array<string, mixed>>, idempotency_key?: string|null, payment_request_id?: string|null}  $payload
     */
    private function idempotencyKey(array $payload): string
    {
        $key = trim((string) ($payload['idempotency_key'] ?? $payload['payment_request_id'] ?? ''));

        return $key;
    }

    private function logPaymentFailure(int|string $accountId, mixed $tableId, float $amount, string $exception): void
    {
        Log::error('Payment confirmation failed', [
            'account_id' => $accountId,
            'table_id' => $tableId,
            'user_id' => Auth::id(),
            'amount' => $amount,
            'exception' => $exception,
        ]);
    }

    /**
     * @return Collection<int, Payment>
     */
    private function paymentsForOperation(PaymentOperation $operation): Collection
    {
        return Payment::query()
            ->with(['paymentMethod', 'user'])
            ->where('payment_operation_id', $operation->id)
            ->orderBy('id')
            ->get();
    }

    private function issueReceipt(Account $account, User $user, CashSession $cashSession): Sale
    {
        $existing = Sale::query()->where('account_id', $account->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $account->loadMissing(['session', 'allocations.orderItem', 'payments']);
        $totals = $this->billing->totalsFor($account);
        $prefix = (string) Setting::get('billing', 'invoice_prefix', 'B001');
        $sale = Sale::query()->create([
            'account_id' => $account->id,
            'table_session_id' => $account->table_session_id,
            'user_id' => $user->id,
            'cash_session_id' => $cashSession->id,
            'sale_number' => $this->sales->nextNumber($prefix, 8),
            'receipt_type' => 'BOLETA',
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'discount_amount' => 0,
            'total' => $totals['total'],
            'status' => SaleStatus::Closed,
            'closed_at' => now(),
            'issued_at' => now(),
        ]);

        foreach ($account->allocations as $allocation) {
            $item = $allocation->orderItem;
            if ($item === null || $item->status === OrderItemStatus::Cancelled) {
                continue;
            }
            $lineTotal = Money::round((float) $allocation->amount);
            SaleItem::query()->create([
                'sale_id' => $sale->id,
                'order_item_id' => $item->id,
                'product_name' => $item->product_name,
                'quantity' => max(1, (int) round((float) $allocation->quantity)),
                'unit_price' => (float) $item->unit_price,
                'subtotal' => $lineTotal,
                'tax_amount' => 0,
                'discount_amount' => 0,
                'total' => $lineTotal,
            ]);
        }

        Payment::query()->where('account_id', $account->id)->update(['sale_id' => $sale->id]);

        return $sale;
    }

    private function assertSplittable(Account $account): void
    {
        if (in_array($account->status, [AccountStatus::Paid, AccountStatus::Cancelled], true)) {
            throw new BusinessConflictException('No se puede dividir una cuenta pagada o cancelada.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $targets
     */
    private function splitByProducts(Account $source, array $targets): void
    {
        foreach ($targets as $targetData) {
            $target = $this->resolveTargetAccount($source, $targetData);
            foreach ($targetData['allocations'] ?? [] as $move) {
                $this->moveAllocationSlice(
                    $source,
                    $target,
                    (int) $move['order_item_id'],
                    isset($move['quantity']) ? (float) $move['quantity'] : null,
                    isset($move['amount']) ? (float) $move['amount'] : null,
                );
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $targets
     */
    private function splitByAmount(Account $source, array $targets): void
    {
        foreach ($targets as $targetData) {
            $amount = Money::round($targetData['amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }

            $target = $this->resolveTargetAccount($source, $targetData);
            $sourceTotal = $this->activeAmount($source);
            if ($amount > $sourceTotal) {
                throw new BusinessConflictException('El monto a dividir supera el total de la cuenta origen.');
            }

            $remainingToMove = $amount;
            $allocations = $source->allocations()->with('orderItem')->lockForUpdate()->get()
                ->filter(fn ($allocation) => $allocation->orderItem?->status !== OrderItemStatus::Cancelled);

            $moved = 0.0;
            $index = 0;
            $count = $allocations->count();
            foreach ($allocations as $allocation) {
                $index++;
                $share = $index === $count
                    ? Money::subtract($amount, $moved)
                    : Money::round(((float) $allocation->amount / $sourceTotal) * $amount);

                if ($share <= 0) {
                    continue;
                }

                $qtyRatio = (float) $allocation->amount > 0
                    ? $share / (float) $allocation->amount
                    : 0;
                $qty = Money::round((float) $allocation->quantity * $qtyRatio);
                $this->applySlice($allocation, $target, $qty, $share);
                $moved = Money::add($moved, $share);
                $remainingToMove = Money::subtract($remainingToMove, $share);
            }
        }
    }

    private function splitEqualParts(Account $source, int $parts): void
    {
        if ($parts < 2) {
            throw new BusinessConflictException('La división en partes iguales requiere al menos 2 partes.');
        }

        $targets = [];
        for ($i = 2; $i <= $parts; $i++) {
            $targets[] = $this->resolveTargetAccount($source, [
                'name' => 'Cuenta '.$i,
                'diner_count' => 1,
            ]);
        }

        $allocations = $source->allocations()->with('orderItem')->lockForUpdate()->get()
            ->filter(fn ($allocation) => $allocation->orderItem?->status !== OrderItemStatus::Cancelled);

        foreach ($allocations as $allocation) {
            $baseAmount = Money::round((float) $allocation->amount / $parts);
            $baseQty = round((float) $allocation->quantity / $parts, 4);
            $assigned = 0.0;
            $assignedQty = 0.0;

            foreach ($targets as $index => $target) {
                $isLast = $index === count($targets) - 1;
                $sliceAmount = $isLast
                    ? Money::subtract((float) $allocation->amount, Money::add($assigned, $baseAmount))
                    : $baseAmount;
                $sliceQty = $isLast
                    ? round((float) $allocation->quantity - $assignedQty - $baseQty, 4)
                    : $baseQty;

                $this->applySlice($allocation->fresh(), $target, $sliceQty, $sliceAmount);
                $assigned = Money::add($assigned, $sliceAmount);
                $assignedQty += $sliceQty;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $targetData
     */
    private function resolveTargetAccount(Account $source, array $targetData): Account
    {
        if (! empty($targetData['account_id'])) {
            $account = Account::query()->whereKey($targetData['account_id'])->lockForUpdate()->first();
            if ($account === null || $account->table_session_id !== $source->table_session_id) {
                throw new NotFoundHttpException('La cuenta destino no existe.');
            }

            return $account;
        }

        return Account::query()->create([
            'table_session_id' => $source->table_session_id,
            'label' => $targetData['name'] ?? 'Cuenta',
            'name' => $targetData['name'] ?? 'Cuenta',
            'diner_count' => (int) ($targetData['diner_count'] ?? 1),
            'is_general' => false,
            'status' => AccountStatus::Open,
            'opened_at' => now(),
        ]);
    }

    private function moveAllocationSlice(Account $source, Account $target, int $orderItemId, ?float $quantity, ?float $amount): void
    {
        $allocation = AccountItemAllocation::query()
            ->where('account_id', $source->id)
            ->where('order_item_id', $orderItemId)
            ->lockForUpdate()
            ->first();

        if ($allocation === null) {
            throw new BusinessConflictException('El producto no está asignado a la cuenta origen.');
        }

        $this->applySlice(
            $allocation,
            $target,
            $quantity ?? (float) $allocation->quantity,
            $amount ?? (float) $allocation->amount,
        );
    }

    private function applySlice(AccountItemAllocation $allocation, Account $target, float $quantity, float $amount): void
    {
        $amount = Money::round($amount);
        if ($amount <= 0) {
            return;
        }
        if ($amount > (float) $allocation->amount + 0.001) {
            throw new BusinessConflictException('La porción a mover supera lo asignado en la cuenta origen.');
        }

        if (Money::subtract((float) $allocation->amount, $amount) <= 0) {
            $allocation->account_id = $target->id;
            $allocation->save();

            return;
        }

        $allocation->amount = Money::subtract((float) $allocation->amount, $amount);
        $allocation->quantity = max(0, round((float) $allocation->quantity - $quantity, 4));
        $allocation->save();

        $existing = AccountItemAllocation::query()
            ->where('account_id', $target->id)
            ->where('order_item_id', $allocation->order_item_id)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            $existing->amount = Money::add($existing->amount, $amount);
            $existing->quantity = round((float) $existing->quantity + $quantity, 4);
            $existing->save();

            return;
        }

        AccountItemAllocation::query()->create([
            'account_id' => $target->id,
            'order_item_id' => $allocation->order_item_id,
            'quantity' => $quantity,
            'amount' => $amount,
        ]);
    }

    private function activeAmount(Account $account): float
    {
        $account->loadMissing('allocations.orderItem');
        $sum = 0.0;
        foreach ($account->allocations as $allocation) {
            if ($allocation->orderItem?->status === OrderItemStatus::Cancelled) {
                continue;
            }
            $sum += (float) $allocation->amount;
        }

        return Money::round($sum);
    }
}
