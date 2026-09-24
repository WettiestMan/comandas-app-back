<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\KitchenTicketStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\TableSessionStatus;
use App\Events\OrderItemCancelled;
use App\Events\OrderItemServed;
use App\Events\OrderSent;
use App\Exceptions\BusinessConflictException;
use App\Models\Account;
use App\Models\AccountItemAllocation;
use App\Models\Allergen;
use App\Models\CancellationReason;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\Modifier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemAllergen;
use App\Models\OrderItemModifier;
use App\Models\Product;
use App\Models\TableSession;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OrderService
{
    public function __construct(
        private BillingService $billing,
        private KitchenService $kitchen,
    ) {}

    public function findSessionOrFail(int|string $sessionId): TableSession
    {
        $session = TableSession::query()->find($sessionId);
        if ($session === null || $session->status !== TableSessionStatus::Open) {
            throw new NotFoundHttpException('La sesión no existe.');
        }

        return $session;
    }

    public function draft(TableSession $session, User $actor): Order
    {
        return DB::transaction(function () use ($session, $actor) {
            $session = TableSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            $existing = Order::query()
                ->where('table_session_id', $session->id)
                ->where('status', OrderStatus::Draft)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing->load(['items.modifiers', 'items.allergens', 'items.allocations', 'items.preparationArea', 'items.product', 'items.cancellationReason']);
            }

            $account = $session->accounts()->where('is_general', true)->first()
                ?? $session->accounts()->first();

            if ($account === null) {
                throw new BusinessConflictException('La sesión no tiene una cuenta disponible.');
            }

            $number = ((int) Order::query()->max('number')) + 1;

            $order = Order::query()->create([
                'account_id' => $account->id,
                'table_session_id' => $session->id,
                'table_id' => $session->table_id,
                'user_id' => $actor->id,
                'order_number' => (string) $number,
                'number' => $number,
                'status' => OrderStatus::Draft,
                'notes' => '',
            ]);

            return $order->load(['items']);
        });
    }

    public function updateDraft(Order $order, string $serviceMode): Order
    {
        return DB::transaction(function () use ($order, $serviceMode) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== OrderStatus::Draft) {
                throw new BusinessConflictException('Solo se puede actualizar un borrador.');
            }

            $session = TableSession::query()->whereKey($order->table_session_id)->lockForUpdate()->first();
            if (! $session || $session->status !== TableSessionStatus::Open) {
                throw new BusinessConflictException('La mesa ya no está abierta.');
            }

            $order->service_mode = $serviceMode;
            $order->save();

            return $order->fresh([
                'items.modifiers',
                'items.allergens',
                'items.allocations',
                'items.preparationArea',
                'items.product',
                'items.cancellationReason',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function addItem(Order $order, array $payload): OrderItem
    {
        return DB::transaction(function () use ($order, $payload) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== OrderStatus::Draft) {
                throw new BusinessConflictException('La comanda ya no es un borrador.');
            }

            $account = Account::query()->whereKey($payload['account_id'])->lockForUpdate()->first();
            if ($account === null || $account->table_session_id !== $order->table_session_id) {
                throw new NotFoundHttpException('La cuenta no existe.');
            }
            if ($account->status === AccountStatus::Paid || $account->status === AccountStatus::Cancelled) {
                throw new BusinessConflictException('No se puede agregar productos a una cuenta pagada o cancelada.');
            }

            $product = Product::query()
                ->with(['allergens', 'preparationArea', 'modifierGroups.modifiers'])
                ->find($payload['product_id']);
            if ($product === null || ! $product->is_active) {
                throw new NotFoundHttpException('El producto no existe.');
            }

            $quantity = max(1, (int) ($payload['quantity'] ?? 1));
            $modifiersPayload = $payload['modifiers'] ?? [];
            $modifiersTotal = 0.0;
            $resolvedModifiers = [];

            foreach ($modifiersPayload as $modifierRow) {
                $modifier = Modifier::query()->with('group')->find($modifierRow['option_id'] ?? null);
                if ($modifier === null || ! $modifier->is_active) {
                    throw new BusinessConflictException('Uno de los modificadores no es válido.');
                }
                if ($product->modifierGroups->isNotEmpty() && ! $product->modifierGroups->contains('id', $modifier->modifier_group_id)) {
                    throw new BusinessConflictException('El modificador no pertenece al producto.');
                }
                $groupId = (int) ($modifierRow['group_id'] ?? $modifier->modifier_group_id);
                if ((int) $modifier->modifier_group_id !== $groupId) {
                    throw new BusinessConflictException('El modificador no pertenece al grupo indicado.');
                }
                $modifiersTotal = Money::add($modifiersTotal, $modifier->price_adjustment);
                $resolvedModifiers[] = $modifier;
            }

            $unitPrice = Money::round((float) $product->price);
            $lineTotal = Money::round(($unitPrice + $modifiersTotal) * $quantity);
            $taxSettings = $this->billing->taxSettings();

            $selectedAllergenIds = collect($payload['allergen_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            $productAllergenIds = $product->allergens->pluck('id');
            $warning = $selectedAllergenIds->intersect($productAllergenIds)->isNotEmpty();

            $item = OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'preparation_area_id' => $product->preparation_area_id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'modifiers_total' => $modifiersTotal,
                'subtotal' => $lineTotal,
                'tax_amount' => 0,
                'total' => $lineTotal,
                'status' => OrderItemStatus::Draft,
                'notes' => $payload['notes'] ?? null,
                'product_name' => $product->name,
                'product_price' => $unitPrice,
                'tax_rate' => $taxSettings['tax_rate'],
                'preparation_time_minutes' => $product->preparation_time_minutes,
                'removed_ingredients' => $payload['removed_ingredients'] ?? [],
                'allergen_warning' => $warning,
                'allergen_acknowledged' => (bool) ($payload['allergen_acknowledged'] ?? false),
            ]);

            foreach ($resolvedModifiers as $modifier) {
                OrderItemModifier::query()->create([
                    'order_item_id' => $item->id,
                    'modifier_id' => $modifier->id,
                    'modifier_group_id' => $modifier->modifier_group_id,
                    'modifier_name' => $modifier->name,
                    'modifier_group_name' => $modifier->group?->name ?? '',
                    'price_adjustment' => $modifier->price_adjustment,
                ]);
            }

            foreach ($selectedAllergenIds as $allergenId) {
                $allergen = Allergen::query()->find($allergenId);
                if ($allergen === null) {
                    continue;
                }
                OrderItemAllergen::query()->create([
                    'order_item_id' => $item->id,
                    'allergen_id' => $allergen->id,
                    'allergen_name' => $allergen->name,
                ]);
            }

            AccountItemAllocation::query()->create([
                'account_id' => $account->id,
                'order_item_id' => $item->id,
                'quantity' => $quantity,
                'amount' => $lineTotal,
            ]);

            $this->billing->refreshStatus($account);

            return $item->fresh(['modifiers', 'allergens', 'allocations', 'preparationArea', 'product', 'cancellationReason']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateItem(OrderItem $item, array $payload): OrderItem
    {
        return DB::transaction(function () use ($item, $payload) {
            $item = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($item->status !== OrderItemStatus::Draft) {
                throw new BusinessConflictException('Solo se pueden editar productos en borrador.');
            }

            $order = Order::query()->whereKey($item->order_id)->lockForUpdate()->firstOrFail();
            $product = $item->product()->with('allergens')->firstOrFail();

            if (array_key_exists('quantity', $payload)) {
                $item->quantity = max(1, (int) $payload['quantity']);
            }
            if (array_key_exists('notes', $payload)) {
                $item->notes = $payload['notes'];
            }
            if (array_key_exists('removed_ingredients', $payload)) {
                $item->removed_ingredients = $payload['removed_ingredients'];
            }
            if (array_key_exists('allergen_acknowledged', $payload)) {
                $item->allergen_acknowledged = (bool) $payload['allergen_acknowledged'];
            }

            if (array_key_exists('modifiers', $payload)) {
                $item->modifiers()->delete();
                $modifiersTotal = 0.0;
                foreach ($payload['modifiers'] as $modifierRow) {
                    $modifier = Modifier::query()->with('group')->find($modifierRow['option_id'] ?? null);
                    if ($modifier === null) {
                        continue;
                    }
                    $modifiersTotal = Money::add($modifiersTotal, $modifier->price_adjustment);
                    OrderItemModifier::query()->create([
                        'order_item_id' => $item->id,
                        'modifier_id' => $modifier->id,
                        'modifier_group_id' => $modifier->modifier_group_id,
                        'modifier_name' => $modifier->name,
                        'modifier_group_name' => $modifier->group?->name ?? '',
                        'price_adjustment' => $modifier->price_adjustment,
                    ]);
                }
                $item->modifiers_total = $modifiersTotal;
            }

            if (array_key_exists('allergen_ids', $payload)) {
                $item->allergens()->delete();
                $selected = collect($payload['allergen_ids'])->map(fn ($id) => (int) $id)->unique();
                foreach ($selected as $allergenId) {
                    $allergen = Allergen::query()->find($allergenId);
                    if ($allergen === null) {
                        continue;
                    }
                    OrderItemAllergen::query()->create([
                        'order_item_id' => $item->id,
                        'allergen_id' => $allergen->id,
                        'allergen_name' => $allergen->name,
                    ]);
                }
                $item->allergen_warning = $selected->intersect($product->allergens->pluck('id'))->isNotEmpty();
            }

            $item->total = Money::round(((float) $item->unit_price + (float) $item->modifiers_total) * (int) $item->quantity);
            $item->subtotal = $item->total;
            $item->save();

            if (array_key_exists('account_id', $payload)) {
                $account = Account::query()->whereKey($payload['account_id'])->lockForUpdate()->first();
                if ($account === null || $account->table_session_id !== $order->table_session_id) {
                    throw new NotFoundHttpException('La cuenta no existe.');
                }
                $item->allocations()->delete();
                AccountItemAllocation::query()->create([
                    'account_id' => $account->id,
                    'order_item_id' => $item->id,
                    'quantity' => $item->quantity,
                    'amount' => $item->total,
                ]);
                $this->billing->refreshStatus($account);
            } else {
                $allocation = $item->allocations()->lockForUpdate()->first();
                if ($allocation) {
                    $allocation->quantity = $item->quantity;
                    $allocation->amount = $item->total;
                    $allocation->save();
                    $this->billing->refreshStatus($allocation->account);
                }
            }

            return $item->fresh(['modifiers', 'allergens', 'allocations', 'preparationArea', 'product', 'cancellationReason']);
        });
    }

    public function deleteDraftItem(OrderItem $item): void
    {
        DB::transaction(function () use ($item) {
            $item = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($item->status !== OrderItemStatus::Draft) {
                throw new BusinessConflictException('El producto ya no es un borrador. Debes cancelarlo.');
            }

            $accountIds = $item->allocations()->pluck('account_id');
            $item->allocations()->delete();
            $item->delete();

            foreach ($accountIds as $accountId) {
                $account = Account::query()->find($accountId);
                if ($account) {
                    $this->billing->refreshStatus($account);
                }
            }
        });
    }

    public function send(Order $order, ?string $serviceMode = null): Order
    {
        return DB::transaction(function () use ($order, $serviceMode) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== OrderStatus::Draft) {
                throw new BusinessConflictException('La comanda ya fue enviada.');
            }

            $items = $order->items()->lockForUpdate()->get();
            if ($items->where('status', OrderItemStatus::Draft)->isEmpty()) {
                throw new BusinessConflictException('No se puede enviar una comanda vacía.');
            }

            $order->loadMissing('session', 'table', 'account');
            $session = $order->session;
            if (! $session || $session->status !== TableSessionStatus::Open) {
                throw new BusinessConflictException('La mesa ya no está abierta.');
            }

            $effectiveMode = $serviceMode ?: $order->service_mode ?: ($session->service_mode ?: 'COORDINATED');
            if ($effectiveMode !== 'AS_READY' && $effectiveMode !== 'COORDINATED') {
                $effectiveMode = 'COORDINATED';
            }

            $sentAt = now();
            $order->status = OrderStatus::Sent;
            $order->sent_at = $sentAt;
            $order->service_mode = $effectiveMode;
            $order->save();

            $pendingItems = $items->where('status', OrderItemStatus::Draft);
            foreach ($pendingItems as $item) {
                $item->loadMissing('product.category');
                $item->status = OrderItemStatus::Pending;
                $item->sent_at = $sentAt;
                $this->kitchen->freezeOnSend($item, $session, $effectiveMode);
            }

            $order->loadMissing('table', 'account');
            $pendingItems->groupBy('preparation_area_id')->each(function ($areaItems, $areaId) use ($order) {
                if (! $areaId) {
                    return;
                }
                $ticket = KitchenTicket::query()->create([
                    'order_id' => $order->id,
                    'preparation_area_id' => $areaId,
                    'table_number' => (string) ($order->table?->displayCode() ?? $order->table_id),
                    'account_label' => $order->account?->displayName(),
                    'status' => KitchenTicketStatus::Pending,
                    'items_count' => $areaItems->count(),
                    'items_ready_count' => 0,
                ]);

                foreach ($areaItems as $item) {
                    KitchenTicketItem::query()->create([
                        'kitchen_ticket_id' => $ticket->id,
                        'order_item_id' => $item->id,
                        'product_name' => $item->product_name,
                        'quantity' => $item->quantity,
                        'status' => KitchenTicketStatus::Pending,
                        'notes' => $item->notes,
                    ]);
                }
            });

            $order = $order->fresh([
                'table',
                'account',
                'items.modifiers',
                'items.allergens',
                'items.allocations',
                'items.preparationArea',
                'items.product',
                'items.cancellationReason',
            ]);

            OrderSent::dispatch($order);
            $this->kitchen->recordOrderSent($order);

            return $order;
        });
    }

    /**
     * @param  array{reason_id: int|string, note?: string|null}  $payload
     */
    public function cancelItem(OrderItem $item, User $actor, array $payload): OrderItem
    {
        return DB::transaction(function () use ($item, $actor, $payload) {
            $item = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($item->status === OrderItemStatus::Draft) {
                throw new BusinessConflictException('Los productos en borrador deben eliminarse, no cancelarse.');
            }
            if (in_array($item->status, [OrderItemStatus::Served, OrderItemStatus::Cancelled], true)) {
                throw new BusinessConflictException('No se puede cancelar un producto servido o ya cancelado.');
            }

            $reason = CancellationReason::query()->where('is_active', true)->find($payload['reason_id']);
            if ($reason === null) {
                throw new NotFoundHttpException('El motivo de cancelación no existe.');
            }
            if ($reason->requires_note && blank($payload['note'] ?? null)) {
                throw new BusinessConflictException('El motivo de cancelación requiere una nota.');
            }

            $item->status = OrderItemStatus::Cancelled;
            $item->cancelled_at = now();
            $item->cancelled_by = $actor->id;
            $item->cancellation_reason_id = $reason->id;
            $item->cancellation_reason = $reason->name;
            $item->cancellation_note = $payload['note'] ?? null;
            $item->save();

            $accountIds = $item->allocations()->pluck('account_id');
            $item->allocations()->delete();

            $ticketItem = $item->ticketItem;
            if ($ticketItem) {
                $ticketItem->status = KitchenTicketStatus::Cancelled;
                $ticketItem->save();
            }

            foreach ($accountIds as $accountId) {
                $account = Account::query()->find($accountId);
                if ($account) {
                    $this->billing->refreshStatus($account);
                }
            }

            $order = $item->order()->lockForUpdate()->first();
            if ($order && $order->items()->whereNot('status', OrderItemStatus::Cancelled)->doesntExist()) {
                $order->status = OrderStatus::Cancelled;
                $order->cancelled_at = now();
                $order->cancelled_by = $actor->id;
                $order->save();
            }

            OrderItemCancelled::dispatch($item);
            $this->kitchen->recordItemCancelled($item);

            return $item->fresh(['modifiers', 'allergens', 'allocations', 'preparationArea', 'product', 'cancellationReason']);
        });
    }

    public function serveItem(OrderItem $item, ?User $actor = null, array $payload = []): OrderItem
    {
        $this->kitchen->serve($item, $actor, $payload);
        $fresh = $item->fresh(['modifiers', 'allergens', 'allocations', 'preparationArea', 'product', 'cancellationReason']);
        OrderItemServed::dispatch($fresh ?? $item);

        return $fresh ?? $item;
    }
}
