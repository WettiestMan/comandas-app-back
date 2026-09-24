<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\OrderStatus;
use App\Enums\TableSessionStatus;
use App\Enums\TableStatus;
use App\Exceptions\BusinessConflictException;
use App\Http\Resources\AccountResource;
use App\Http\Resources\AllocationResource;
use App\Http\Resources\DinerResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\TableResource;
use App\Http\Resources\TableSessionResource;
use App\Models\Account;
use App\Models\AccountItemAllocation;
use App\Models\Payment;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class TableService
{
    public function __construct(private BillingService $billing) {}

    /**
     * @return Collection<int, Table>
     */
    public function list(): Collection
    {
        return Table::query()
            ->with([
                'activeSession.waiter',
                'activeSession.openedByUser',
                'activeSession.accounts.allocations.orderItem',
                'activeSession.accounts.payments',
                'activeSession.orders.items',
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function findOrFail(int|string $id): Table
    {
        $table = Table::query()->find($id);
        if ($table === null) {
            throw new NotFoundHttpException('La mesa no existe.');
        }

        return $table;
    }

    /**
     * @return Collection<int, User>
     */
    public function waiters(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('slug', 'mesero'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @param  array{diner_count: int, waiter_id: int|string, notes?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function open(Table $table, User $actor, array $payload): array
    {
        return DB::transaction(function () use ($table, $actor, $payload) {
            $table = Table::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();

            if (! $table->is_active || $table->status === TableStatus::OutOfService) {
                throw new BusinessConflictException('No se puede abrir una mesa fuera de servicio.');
            }

            if ($table->status !== TableStatus::Available || $table->activeSession()->exists()) {
                throw new BusinessConflictException('La mesa ya se encuentra ocupada.');
            }

            $dinerCount = (int) $payload['diner_count'];

            $waiter = User::query()->whereKey($payload['waiter_id'])->where('is_active', true)->first();
            if ($waiter === null) {
                throw new BusinessConflictException('El mesero seleccionado no es válido.');
            }

            $session = TableSession::query()->create([
                'table_id' => $table->id,
                'opened_by' => $actor->id,
                'waiter_id' => $waiter->id,
                'diners_count' => $dinerCount,
                'status' => TableSessionStatus::Open,
                'opened_at' => now(),
                'notes' => $payload['notes'] ?? null,
                'service_mode' => $this->resolveServiceMode($payload['service_mode'] ?? null),
            ]);

            Account::query()->create([
                'table_session_id' => $session->id,
                'label' => 'Cuenta General',
                'name' => 'Cuenta General',
                'diner_count' => $dinerCount,
                'is_general' => true,
                'status' => AccountStatus::Open,
                'opened_at' => now(),
            ]);

            $table->status = TableStatus::Occupied;
            $table->save();

            return $this->serviceSnapshot($table->fresh());
        });
    }

    /**
     * @return array{session: array<string, mixed>, table: array<string, mixed>}
     */
    public function close(Table $table, User $actor): array
    {
        return DB::transaction(function () use ($table, $actor) {
            $table = Table::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            $session = TableSession::query()
                ->where('table_id', $table->id)
                ->where('status', TableSessionStatus::Open)
                ->lockForUpdate()
                ->first();

            if ($session === null) {
                throw new BusinessConflictException('La mesa no tiene una sesión abierta.');
            }

            $session->load(['accounts.allocations.orderItem', 'accounts.payments', 'orders.items']);

            foreach ($session->accounts as $account) {
                $totals = $this->billing->totalsFor($account);
                if (
                    in_array($account->status, [AccountStatus::Open, AccountStatus::PartiallyPaid], true)
                    && $totals['pending_balance'] > 0
                ) {
                    throw new BusinessConflictException('No se puede liberar la mesa mientras existan cuentas abiertas o con saldo.');
                }
            }

            $draft = $session->orders->firstWhere('status', OrderStatus::Draft);
            if ($draft && $draft->items->isNotEmpty()) {
                throw new BusinessConflictException('No se puede liberar la mesa mientras exista un borrador con productos.');
            }

            $session->status = TableSessionStatus::Closed;
            $session->closed_by = $actor->id;
            $session->closed_at = now();
            $session->save();

            $table->status = TableStatus::Available;
            $table->save();

            $session->load(['waiter', 'openedByUser', 'orders']);

            return [
                'session' => (new TableSessionResource($session))->resolve(),
                'table' => (new TableResource($table->fresh(['activeSession'])))->resolve(),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function serviceSnapshot(Table $table): array
    {
        $table->load(['activeSession.waiter', 'activeSession.openedByUser']);
        $session = $table->activeSession;
        $settings = $this->billing->taxSettings();

        if ($session === null) {
            return [
                'table' => (new TableResource($table))->resolve(),
                'session' => null,
                'diners' => [],
                'accounts' => [],
                'allocations' => [],
                'orders' => [],
                'payments' => [],
                'tax_percent' => $settings['tax_percent'],
                'include_tax_in_prices' => $settings['include_tax_in_prices'],
                'service_charge_percent' => $settings['service_charge_percent'],
            ];
        }

        $session->load([
            'diners',
            'waiter',
            'openedByUser',
            'orders.items.modifiers',
            'orders.items.allergens',
            'orders.items.allocations',
            'orders.items.preparationArea',
            'orders.items.product',
            'orders.items.cancellationReason',
            'accounts.assignedDiners',
            'accounts.allocations.orderItem',
            'accounts.payments.paymentMethod',
        ]);

        $allocations = AccountItemAllocation::query()
            ->whereIn('account_id', $session->accounts->pluck('id'))
            ->get();

        $payments = Payment::query()
            ->with('paymentMethod')
            ->whereIn('account_id', $session->accounts->pluck('id'))
            ->orderBy('id')
            ->get();

        return [
            'table' => (new TableResource($table))->resolve(),
            'session' => (new TableSessionResource($session))->resolve(),
            'diners' => DinerResource::collection($session->diners)->resolve(),
            'accounts' => AccountResource::collection($session->accounts)->resolve(),
            'allocations' => AllocationResource::collection($allocations)->resolve(),
            'orders' => OrderResource::collection($session->orders)->resolve(),
            'payments' => PaymentResource::collection($payments)->resolve(),
            'tax_percent' => $settings['tax_percent'],
            'include_tax_in_prices' => $settings['include_tax_in_prices'],
            'service_charge_percent' => $settings['service_charge_percent'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function updateServiceMode(Table $table, string $mode): array
    {
        $session = $table->activeSession;
        if ($session === null) {
            throw new BusinessConflictException('La mesa no tiene una atención vigente.');
        }

        return $this->updateSessionServiceMode($session, $mode);
    }

    /**
     * @return array<string, mixed>
     */
    public function updateSessionServiceMode(TableSession $session, string $mode): array
    {
        if ($session->status !== TableSessionStatus::Open) {
            throw new BusinessConflictException('La atención ya está cerrada.');
        }
        $session->service_mode = $this->resolveServiceMode($mode);
        $session->save();

        return (new TableSessionResource($session->fresh(['waiter', 'openedByUser', 'orders'])))->resolve();
    }

    private function resolveServiceMode(?string $mode): string
    {
        $normalized = strtoupper((string) $mode);
        if (in_array($normalized, ['AS_READY', 'COORDINATED'], true)) {
            return $normalized;
        }

        return KitchenService::defaultServiceMode();
    }
}
