<?php

namespace App\Services;

use App\Enums\KitchenTicketStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\TableSessionStatus;
use App\Exceptions\BusinessConflictException;
use App\Models\CancellationReason;
use App\Models\KitchenEvent;
use App\Models\KitchenOperation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PreparationArea;
use App\Models\Setting;
use App\Models\TableSession;
use App\Models\User;
use App\Support\ApiDate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class KitchenService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @return array<string, mixed>
     */
    public function board(?string $areaId = null): array
    {
        $items = $this->activeItems()
            ->when($areaId && $areaId !== 'all', function ($query) use ($areaId) {
                $query->where(function ($inner) use ($areaId) {
                    $inner->where('preparation_area_id', $areaId)
                        ->orWhereHas('preparationArea', fn ($area) => $area->where('slug', $areaId));
                });
            })
            ->get()
            ->map(fn (OrderItem $item) => $this->serialize($item))
            ->values();

        $areas = PreparationArea::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PreparationArea $area) => [
                'id' => (string) $area->id,
                'name' => $area->name,
                'slug' => $area->slug,
                'color' => $this->areaColor($area),
            ])
            ->values();

        $pending = (int) $items->sum(fn ($item) => (int) ($item['pending_qty'] ?? 0));
        $preparing = (int) $items->sum(fn ($item) => (int) ($item['preparing_qty'] ?? 0));
        $ready = (int) $items->sum(fn ($item) => (int) ($item['available_qty'] ?? 0));

        return [
            'shift_label' => 'Turno activo',
            'areas' => $areas,
            'metrics' => [
                'pending' => $pending,
                'preparing' => $preparing,
                'ready' => $ready,
                'delayed' => 0,
            ],
            'items' => $items,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function coordination(?string $course = null): array
    {
        $pass = $this->passBoard();
        $groups = $pass['to_coordinate'];
        if ($course && $course !== 'all') {
            $groups = array_values(array_filter(
                $groups,
                fn (array $group) => ($group['service_course'] ?? '') === $course,
            ));
        }

        $items = [];
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $items[] = $item;
            }
        }

        return [
            'items' => $items,
            'groups' => $groups,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dispatch(): array
    {
        $pass = $this->passBoard();

        return [
            'items' => collect($pass['ready_to_serve'])
                ->flatMap(fn (array $group) => $group['items'])
                ->values()
                ->all(),
            'groups' => $pass['ready_to_serve'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function passBoard(int $servedPage = 1): array
    {
        $serialized = $this->activeItems()
            ->get()
            ->map(fn (OrderItem $item) => $this->serialize($item))
            ->values();

        $rows = $serialized->all();

        return [
            'tables' => $this->buildPassTables($rows, 'active'),
            'completed' => $this->buildPassTables($rows, 'completed'),
            'to_coordinate' => $this->buildCoordinateGroups($rows),
            'ready_to_serve' => $this->buildReadyGroups($rows),
            'served' => $this->servedHistory($servedPage),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function events(int $afterId = 0, ?User $actor = null): array
    {
        $actor?->loadMissing('roles.permissions');
        $query = KitchenEvent::query()
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(100);

        if ($actor && ! $actor->hasPermission('kds.ver')) {
            $query->whereIn('type', ['ORDER_SENT', 'QUANTITY_RELEASED', 'QUANTITY_SERVED', 'ITEM_CANCELLED']);
            if ($actor->hasRole('mesero')) {
                $query->whereHas('session', fn ($session) => $session->where('waiter_id', $actor->id));
            }
        }

        $events = $query->get()->map(fn (KitchenEvent $event) => [
            'id' => (int) $event->id,
            'type' => $event->type,
            'table_id' => $event->table_id ? (string) $event->table_id : null,
            'table_session_id' => $event->table_session_id ? (string) $event->table_session_id : null,
            'order_item_id' => $event->order_item_id ? (string) $event->order_item_id : null,
            'payload' => $event->payload ?? [],
            'created_at' => ApiDate::iso($event->created_at),
        ])->values();

        return [
            'last_id' => (int) ($events->last()['id'] ?? $afterId),
            'events' => $events,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function start(OrderItem $item, ?User $actor = null, array $payload = []): array
    {
        return DB::transaction(function () use ($item, $actor, $payload) {
            $replay = $this->replayIfDuplicate($payload['idempotency_key'] ?? null);
            if ($replay) {
                return $replay;
            }
            $item = $this->lockItem($item);
            $this->assertVersion($item, $payload['version'] ?? null);
            if (in_array($item->status, [OrderItemStatus::Cancelled, OrderItemStatus::Rejected, OrderItemStatus::Draft, OrderItemStatus::Served], true)) {
                throw new BusinessConflictException('No se puede iniciar la preparación de este producto.');
            }
            $pending = $this->pendingQty($item);
            if ($pending < 1) {
                return $this->serialize($this->fresh($item));
            }
            $requested = array_key_exists('quantity', $payload) ? (int) $payload['quantity'] : $pending;
            if ($requested < 1 || $requested > $pending) {
                throw new BusinessConflictException('La cantidad a iniciar no está disponible.');
            }
            $qty = $requested;
            $openingLote = $this->startedQty($item) <= (int) $item->prepared_qty;
            $item->started_qty = $this->startedQty($item) + $qty;
            if ($openingLote || ! $item->started_at) {
                $item->started_at = now();
            }
            $item->started_by = $actor?->id;
            $this->applyDerivedStatus($item);
            $this->bumpVersion($item);
            $item->save();
            $operation = $this->recordOperation($item, $actor, 'START', $qty, $payload);
            $this->inventory->consumeForStartedUnits($item, $operation, $actor);
            $this->syncTicket($item, KitchenTicketStatus::InPreparation);
            $this->syncOrderProgress($item);
            $this->emit('PREP_STARTED', $item);

            return $this->serialize($this->fresh($item));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function ready(OrderItem $item, ?User $actor = null, array $payload = []): array
    {
        return DB::transaction(function () use ($item, $actor, $payload) {
            $replay = $this->replayIfDuplicate($payload['idempotency_key'] ?? null);
            if ($replay) {
                return $replay;
            }
            $item = $this->lockItem($item);
            $this->assertVersion($item, $payload['version'] ?? null);
            if (! in_array($item->status, [OrderItemStatus::Pending, OrderItemStatus::InPreparation], true)) {
                throw new BusinessConflictException('Solo se puede marcar preparado un plato pendiente o en preparación.');
            }
            $preparing = $this->preparingQty($item);
            if ($preparing < 1) {
                throw new BusinessConflictException('Inicia la preparación antes de marcar el producto como preparado.');
            }
            $requested = array_key_exists('quantity', $payload) ? (int) $payload['quantity'] : $preparing;
            if ($requested < 1 || $requested > $preparing) {
                throw new BusinessConflictException('La cantidad a preparar no está disponible.');
            }
            $qty = $requested;
            $item->prepared_qty = (int) $item->prepared_qty + $qty;
            $item->ready_at = now();
            $item->prepared_by = $actor?->id;
            if ($this->serviceMode($item) === 'AS_READY') {
                $item->released_qty = (int) $item->prepared_qty;
                $item->prepared_at = $item->prepared_at ?? now();
                $item->released_by = $actor?->id;
            }
            $this->applyDerivedStatus($item);
            $this->bumpVersion($item);
            $item->save();
            $this->recordOperation($item, $actor, 'PREPARE', $qty, $payload);
            $this->syncTicket(
                $item,
                $this->preparingQty($item) === 0 && $this->pendingQty($item) === 0
                    ? KitchenTicketStatus::Ready
                    : KitchenTicketStatus::InPreparation,
            );
            $this->syncOrderProgress($item);
            $this->emit('QUANTITY_PREPARED', $item, ['quantity' => $qty]);
            if ($this->serviceMode($item) === 'AS_READY') {
                $this->emit('QUANTITY_RELEASED', $item, ['quantity' => $qty]);
            }

            return $this->serialize($this->fresh($item));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function release(OrderItem $item, ?User $actor = null, array $payload = []): array
    {
        return DB::transaction(function () use ($item, $actor, $payload) {
            $replay = $this->replayIfDuplicate($payload['idempotency_key'] ?? null);
            if ($replay) {
                return $replay;
            }
            $item = $this->lockItem($item);
            $this->assertVersion($item, $payload['version'] ?? null);
            $available = $this->toRelease($item);
            $qty = min((int) ($payload['quantity'] ?? $available), $available);
            if ($qty < 1) {
                throw new BusinessConflictException('No hay cantidades preparadas pendientes de liberar.');
            }
            $item->released_qty = (int) $item->released_qty + $qty;
            $item->prepared_at = $item->prepared_at ?? now();
            $item->released_by = $actor?->id;
            $this->applyDerivedStatus($item);
            $this->bumpVersion($item);
            $item->save();
            $this->recordOperation($item, $actor, 'RELEASE', $qty, $payload);
            $this->syncTicket($item, KitchenTicketStatus::Ready);
            $this->syncOrderProgress($item);
            $this->emit('QUANTITY_RELEASED', $item, ['quantity' => $qty]);

            return $this->serialize($this->fresh($item));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function releaseGroup(array $payload, ?User $actor = null): array
    {
        return DB::transaction(function () use ($payload, $actor) {
            $sessionId = (string) $payload['table_session_id'];
            $orderId = isset($payload['order_id']) ? (string) $payload['order_id'] : null;
            $course = isset($payload['service_course']) ? (string) $payload['service_course'] : '';
            $partial = (bool) ($payload['partial'] ?? false);

            $candidates = $this->activeItems()->get()->filter(function (OrderItem $item) use ($sessionId, $orderId, $course) {
                $row = $this->serialize($item);
                if ($row['table_session_id'] !== $sessionId) {
                    return false;
                }
                if ($course !== '' && $row['service_course'] !== $course) {
                    return false;
                }
                if ($orderId && $row['order_id'] !== $orderId) {
                    return false;
                }
                if ($this->serviceMode($item) !== 'COORDINATED') {
                    return false;
                }

                return $this->toRelease($item) > 0 || $this->toPrepare($item) > 0;
            });

            if ($candidates->isEmpty()) {
                throw new BusinessConflictException('No hay productos para liberar en este grupo.');
            }

            $complete = $candidates->every(fn (OrderItem $item) => $this->toPrepare($item) === 0);
            if (! $complete && ! $partial) {
                throw new BusinessConflictException('El grupo aún no está completo. Usa una liberación parcial autorizada.');
            }
            if ($partial) {
                $reason = CancellationReason::query()->where('is_active', true)->find($payload['reason_id'] ?? null);
                if ($reason === null) {
                    throw new BusinessConflictException('La liberación parcial requiere un motivo registrado.');
                }
            }

            $overrides = collect($payload['items'] ?? [])->keyBy(fn ($row) => (string) ($row['id'] ?? ''));

            return $candidates
                ->filter(fn (OrderItem $item) => $this->toRelease($item) > 0)
                ->map(function (OrderItem $item) use ($actor, $overrides, $payload) {
                    $qty = $overrides->has((string) $item->id)
                        ? (int) $overrides->get((string) $item->id)['quantity']
                        : $this->toRelease($item);

                    return $this->release($item, $actor, [
                        'quantity' => $qty,
                        'reason_id' => $payload['reason_id'] ?? null,
                        'note' => $payload['note'] ?? null,
                        'idempotency_key' => ($payload['idempotency_key'] ?? null)
                            ? $payload['idempotency_key'].':'.$item->id
                            : null,
                    ]);
                })
                ->values()
                ->all();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function serve(OrderItem $item, ?User $actor = null, array $payload = []): array
    {
        return DB::transaction(function () use ($item, $actor, $payload) {
            $replay = $this->replayIfDuplicate($payload['idempotency_key'] ?? null);
            if ($replay) {
                return $replay;
            }
            $item = $this->lockItem($item);
            $this->assertVersion($item, $payload['version'] ?? null);
            $this->hydrateLegacyQuantities($item);

            $available = $this->toServe($item);
            if (array_key_exists('quantity', $payload) && $payload['quantity'] !== null && $payload['quantity'] !== '') {
                $requested = (int) $payload['quantity'];
                if ($requested < 1 || $requested > $available) {
                    throw new BusinessConflictException('La cantidad a entregar no está disponible.');
                }
                $qty = $requested;
            } else {
                $qty = $available;
            }
            if ($qty < 1) {
                throw new BusinessConflictException('No hay unidades liberadas pendientes de entregar.');
            }

            $item->served_qty = (int) $item->served_qty + $qty;
            $item->served_at = $item->served_at ?? now();
            $item->served_by = $actor?->id;
            $this->applyDerivedStatus($item);
            $this->bumpVersion($item);
            $item->save();
            $this->recordOperation($item, $actor, 'SERVE', $qty, $payload);
            if ($this->toServe($item) === 0 && (int) $item->served_qty >= (int) $item->quantity) {
                $this->syncTicket($item, KitchenTicketStatus::Completed);
            }
            $this->syncOrderProgress($item);
            $this->emit('QUANTITY_SERVED', $item, ['quantity' => $qty]);

            return $this->serialize($this->fresh($item));
        });
    }

    /**
     * @param  list<int|string>|array<int, array{id: int|string, quantity?: int}>  $ids
     * @return list<array<string, mixed>>
     */
    public function serveGroup(array $ids, ?User $actor = null, array $payload = []): array
    {
        $rows = $ids;
        if (isset($payload['items']) && is_array($payload['items'])) {
            $rows = $payload['items'];
        }

        return DB::transaction(function () use ($rows, $actor, $payload) {
            $normalized = collect($rows)
                ->map(function ($row) {
                    if (is_array($row)) {
                        return ['id' => $row['id'] ?? null, 'quantity' => $row['quantity'] ?? null];
                    }

                    return ['id' => $row, 'quantity' => null];
                })
                ->sortBy('id')
                ->values();

            return $normalized->map(function (array $row) use ($actor, $payload) {
                $id = $row['id'];
                $item = OrderItem::query()->find($id);
                if ($item === null) {
                    throw new NotFoundHttpException('El producto no existe.');
                }
                if ($this->serviceMode($item) === 'COORDINATED') {
                    throw new BusinessConflictException('Esta comanda es de entrega conjunta. Confirma el grupo completo.');
                }

                return $this->serve($item, $actor, [
                    'quantity' => $row['quantity'],
                    'idempotency_key' => ($payload['idempotency_key'] ?? null) ? $payload['idempotency_key'].':'.$id : null,
                ]);
            })->all();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function serveOrder(Order $order, ?User $actor = null, array $payload = []): array
    {
        return DB::transaction(function () use ($order, $actor, $payload) {
            $items = OrderItem::query()
                ->where('order_id', $order->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw new BusinessConflictException('La comanda no tiene productos para entregar.');
            }

            $key = isset($payload['idempotency_key']) ? (string) $payload['idempotency_key'] : null;
            $first = $items->first();
            if ($key && $first) {
                $existing = KitchenOperation::query()->where('idempotency_key', $key.':'.$first->id)->first();
                if ($existing) {
                    return $items->map(fn (OrderItem $item) => $this->serialize($this->fresh($item)))->values()->all();
                }
            }

            $active = $items->filter(fn (OrderItem $item) => ! in_array($item->status, [
                OrderItemStatus::Cancelled,
                OrderItemStatus::Rejected,
                OrderItemStatus::Draft,
            ], true));

            if ($active->isEmpty()) {
                throw new BusinessConflictException('La comanda no tiene unidades vigentes para entregar.');
            }

            $modes = $active->map(fn (OrderItem $item) => $this->serviceMode($item))->unique();
            if ($modes->contains('AS_READY')) {
                throw new BusinessConflictException('Esta comanda es de entrega individual.');
            }
            if ($active->contains(fn (OrderItem $item) => $this->toPrepare($item) > 0)) {
                throw new BusinessConflictException('Todavía faltan unidades por preparar en esta comanda.');
            }

            $deliverable = $active->sum(fn (OrderItem $item) => $this->toRelease($item) + $this->toServe($item));
            if ($deliverable < 1) {
                throw new BusinessConflictException('No hay unidades pendientes de entregar en esta comanda.');
            }

            return $active->map(function (OrderItem $item) use ($actor, $key) {
                $toRelease = $this->toRelease($item);
                if ($toRelease > 0) {
                    $this->release($item, $actor, [
                        'quantity' => $toRelease,
                        'idempotency_key' => $key ? $key.':rel:'.$item->id : null,
                    ]);
                    $item = $this->lockItem($item);
                }

                return $this->serve($item, $actor, [
                    'quantity' => $this->toServe($item),
                    'idempotency_key' => $key ? $key.':'.$item->id : null,
                ]);
            })->values()->all();
        });
    }

    /**
     * @param  array{reason_id: int|string, note?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function cancel(OrderItem $item, array $payload, ?User $actor = null): array
    {
        return $this->closeWithReason($item, $payload, OrderItemStatus::Cancelled, $actor);
    }

    /**
     * @param  array{reason_id: int|string, note?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function reject(OrderItem $item, array $payload, ?User $actor = null): array
    {
        return $this->closeWithReason($item, $payload, OrderItemStatus::Rejected, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function history(OrderItem $item): array
    {
        $serialized = $this->serialize($this->fresh($item));
        $operations = KitchenOperation::query()
            ->where('order_item_id', $item->id)
            ->orderBy('id')
            ->get()
            ->map(fn (KitchenOperation $operation) => [
                'type' => $operation->type,
                'quantity' => (int) $operation->quantity,
                'note' => $operation->note,
                'at' => ApiDate::iso($operation->created_at),
            ])
            ->values();

        return ['item' => $serialized, 'operations' => $operations];
    }

    public function freezeOnSend(OrderItem $item, TableSession $session, ?string $orderMode = null): void
    {
        $item->service_mode = $orderMode ?: $session->service_mode ?: self::defaultServiceMode();
        $item->service_course = $item->service_course ?: self::courseFromCategory($item->product?->category?->name);
        $item->started_qty = 0;
        $item->prepared_qty = 0;
        $item->released_qty = 0;
        $item->served_qty = 0;
        $item->kitchen_version = 0;
        $item->save();
    }

    public function recordOrderSent(Order $order): void
    {
        foreach ($order->items as $item) {
            if ($item->status === OrderItemStatus::Pending) {
                $this->emit('ORDER_SENT', $item);
            }
        }
    }

    public function recordItemCancelled(OrderItem $item): void
    {
        $this->emit('ITEM_CANCELLED', $item);
    }

    public static function defaultServiceMode(): string
    {
        $mode = strtoupper((string) Setting::get('general', 'default_service_mode', 'COORDINATED'));

        return in_array($mode, ['AS_READY', 'COORDINATED'], true) ? $mode : 'COORDINATED';
    }

    public static function courseFromCategory(?string $category): string
    {
        return match ($category) {
            'Entradas y Piques', 'Entradas' => 'STARTER',
            'Platos Fuertes / Fondos', 'Fondos' => 'MAIN',
            'Postres' => 'DESSERT',
            'Bebidas y Coctelería', 'Bebidas' => 'DRINK',
            default => 'OTHER',
        };
    }

    /**
     * @param  iterable<int, OrderItem>  $items
     * @return array{ready_to_serve_qty: int, pending_prep_qty: int, waiting_release_qty: int, preparing_qty: int}
     */
    public function sessionQuantities($items): array
    {
        $ready = 0;
        $pending = 0;
        $waiting = 0;
        $preparing = 0;
        foreach ($items as $item) {
            if (in_array($item->status, [OrderItemStatus::Draft, OrderItemStatus::Cancelled, OrderItemStatus::Rejected], true)) {
                continue;
            }
            $ready += $this->toServe($item);
            $pending += $this->pendingQty($item);
            $waiting += $this->toRelease($item);
            $preparing += $this->preparingQty($item);
        }

        return [
            'ready_to_serve_qty' => $ready,
            'pending_prep_qty' => $pending,
            'waiting_release_qty' => $waiting,
            'preparing_qty' => $preparing,
        ];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<OrderItem>
     */
    public function activeItems()
    {
        return OrderItem::query()
            ->with([
                'order.table',
                'order.session.waiter',
                'order.waiter',
                'order.account',
                'product.category',
                'preparationArea',
                'modifiers',
                'allergens',
                'allocations.account',
                'cancellationReason',
            ])
            ->whereNotIn('status', [
                OrderItemStatus::Draft->value,
                OrderItemStatus::Cancelled->value,
                OrderItemStatus::Rejected->value,
            ])
            ->whereHas('order.session', fn ($query) => $query->where('status', TableSessionStatus::Open));
    }

    private function lockItem(OrderItem $item): OrderItem
    {
        $locked = OrderItem::query()->whereKey($item->id)->lockForUpdate()->first();
        if ($locked === null) {
            throw new NotFoundHttpException('El producto no existe.');
        }

        return $locked;
    }

    private function fresh(OrderItem $item): OrderItem
    {
        return $item->fresh([
            'order.table',
            'order.session.waiter',
            'order.waiter',
            'order.account',
            'product.category',
            'preparationArea',
            'modifiers',
            'allergens',
            'allocations.account',
            'cancellationReason',
        ]) ?? $item;
    }

    /**
     * @param  array{reason_id: int|string, note?: string|null}  $payload
     * @return array<string, mixed>
     */
    private function closeWithReason(OrderItem $item, array $payload, OrderItemStatus $status, ?User $actor): array
    {
        return DB::transaction(function () use ($item, $payload, $status, $actor) {
            $item = $this->lockItem($item);
            if (in_array($item->status, [OrderItemStatus::Served, OrderItemStatus::Cancelled, OrderItemStatus::Rejected], true)) {
                throw new BusinessConflictException('El producto ya está cerrado.');
            }
            if ((int) $item->served_qty > 0 && (int) $item->served_qty < (int) $item->quantity) {
                throw new BusinessConflictException('Hay unidades ya entregadas. No se puede anular toda la línea.');
            }
            $reason = CancellationReason::query()->where('is_active', true)->find($payload['reason_id']);
            if ($reason === null) {
                throw new NotFoundHttpException('El motivo no existe.');
            }
            $item->status = $status;
            $item->cancelled_at = now();
            $item->cancelled_by = $actor?->id;
            $item->cancellation_reason_id = $reason->id;
            $item->cancellation_reason = $reason->name;
            $item->cancellation_note = $payload['note'] ?? null;
            $this->bumpVersion($item);
            $item->save();
            $this->recordOperation($item, $actor, $status === OrderItemStatus::Rejected ? 'REJECT' : 'CANCEL', (int) $item->quantity, $payload);
            $this->syncTicket($item, KitchenTicketStatus::Cancelled);
            $this->syncOrderProgress($item);
            $this->emit('ITEM_CANCELLED', $item);

            return $this->serialize($this->fresh($item));
        });
    }

    private function applyDerivedStatus(OrderItem $item): void
    {
        if (in_array($item->status, [OrderItemStatus::Cancelled, OrderItemStatus::Rejected, OrderItemStatus::Draft], true)) {
            return;
        }
        $qty = (int) $item->quantity;
        $prepared = (int) $item->prepared_qty;
        $released = (int) $item->released_qty;
        $served = (int) $item->served_qty;

        if ($served >= $qty && $qty > 0) {
            $item->status = OrderItemStatus::Served;

            return;
        }
        if ($released >= $qty) {
            $item->status = OrderItemStatus::ReadyToServe;

            return;
        }
        if ($prepared >= $qty) {
            $item->status = $this->serviceMode($item) === 'AS_READY'
                ? OrderItemStatus::ReadyToServe
                : OrderItemStatus::WaitingCoordination;

            return;
        }
        if ($prepared > 0 || $this->startedQty($item) > $prepared) {
            $item->status = OrderItemStatus::InPreparation;

            return;
        }
        $item->status = OrderItemStatus::Pending;
    }

    private function hydrateLegacyQuantities(OrderItem $item): void
    {
        $qty = (int) $item->quantity;
        if ((int) $item->prepared_qty === 0 && (int) $item->released_qty === 0 && (int) $item->served_qty === 0) {
            if (in_array($item->status, [OrderItemStatus::Ready, OrderItemStatus::WaitingCoordination, OrderItemStatus::ReadyToServe], true)) {
                $item->prepared_qty = $qty;
                if ($item->status === OrderItemStatus::ReadyToServe || $this->serviceMode($item) === 'AS_READY') {
                    $item->released_qty = $qty;
                }
            }
            if ($item->status === OrderItemStatus::Served) {
                $item->prepared_qty = $qty;
                $item->released_qty = $qty;
                $item->served_qty = $qty;
            }
        }
    }

    private function startedQty(OrderItem $item): int
    {
        return max((int) $item->started_qty, (int) $item->prepared_qty);
    }

    private function pendingQty(OrderItem $item): int
    {
        return max(0, (int) $item->quantity - $this->startedQty($item));
    }

    private function preparingQty(OrderItem $item): int
    {
        return max(0, $this->startedQty($item) - (int) $item->prepared_qty);
    }

    private function availableQty(OrderItem $item): int
    {
        return max(0, (int) $item->prepared_qty - (int) $item->served_qty);
    }

    private function toPrepare(OrderItem $item): int
    {
        return max(0, (int) $item->quantity - (int) $item->prepared_qty);
    }

    private function toRelease(OrderItem $item): int
    {
        return max(0, (int) $item->prepared_qty - (int) $item->released_qty);
    }

    private function toServe(OrderItem $item): int
    {
        return max(0, (int) $item->released_qty - (int) $item->served_qty);
    }

    private function bumpVersion(OrderItem $item): void
    {
        $item->kitchen_version = (int) $item->kitchen_version + 1;
    }

    private function assertVersion(OrderItem $item, mixed $version): void
    {
        if ($version === null || $version === '') {
            return;
        }
        if ((int) $version !== (int) $item->kitchen_version) {
            throw new BusinessConflictException('El producto cambió. Consulta el estado actual e inténtalo de nuevo.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordOperation(OrderItem $item, ?User $actor, string $type, int $quantity, array $payload): KitchenOperation
    {
        return KitchenOperation::query()->create([
            'order_item_id' => $item->id,
            'user_id' => $actor?->id,
            'type' => $type,
            'quantity' => $quantity,
            'idempotency_key' => $payload['idempotency_key'] ?? null,
            'reason_id' => $payload['reason_id'] ?? null,
            'note' => $payload['note'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function replayIfDuplicate(?string $key): ?array
    {
        if (! $key) {
            return null;
        }
        $existing = KitchenOperation::query()->where('idempotency_key', $key)->first();
        if ($existing === null) {
            return null;
        }

        return $this->serialize($this->fresh($existing->item ?? OrderItem::query()->findOrFail($existing->order_item_id)));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function emit(string $type, OrderItem $item, array $extra = []): void
    {
        $callback = function () use ($type, $item, $extra): void {
            $item->loadMissing('order');
            KitchenEvent::query()->create([
                'type' => $type,
                'table_id' => $item->order?->table_id,
                'table_session_id' => $item->order?->table_session_id,
                'order_item_id' => $item->id,
                'payload' => array_merge([
                    'order_id' => (string) $item->order_id,
                    'kitchen_version' => (int) $item->kitchen_version,
                    'prepared_qty' => (int) $item->prepared_qty,
                    'released_qty' => (int) $item->released_qty,
                    'served_qty' => (int) $item->served_qty,
                    'table_name' => $item->order?->table?->displayCode(),
                    'to_serve_qty' => $this->toServe($item),
                ], $extra),
                'created_at' => now(),
            ]);
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($callback);
        } else {
            $callback();
        }
    }

    private function syncTicket(OrderItem $item, KitchenTicketStatus $status): void
    {
        $ticketItem = $item->ticketItem;
        if ($ticketItem === null) {
            return;
        }
        $ticketItem->status = $status;
        if ($status === KitchenTicketStatus::InPreparation) {
            $ticketItem->started_at = $ticketItem->started_at ?? now();
        }
        if (in_array($status, [KitchenTicketStatus::Ready, KitchenTicketStatus::Completed, KitchenTicketStatus::Cancelled], true)) {
            $ticketItem->completed_at = $ticketItem->completed_at ?? now();
        }
        $ticketItem->save();
    }

    private function syncOrderProgress(OrderItem $item): void
    {
        $order = Order::query()->whereKey($item->order_id)->lockForUpdate()->with('items')->first();
        if (! $order) {
            return;
        }
        $open = $order->items->filter(fn (OrderItem $row) => ! in_array($row->status, [
            OrderItemStatus::Served,
            OrderItemStatus::Cancelled,
            OrderItemStatus::Rejected,
            OrderItemStatus::Draft,
        ], true));
        if ($open->isEmpty()) {
            $order->status = OrderStatus::Completed;
            $order->completed_at = $order->completed_at ?? now();
            $order->save();

            return;
        }
        if ($order->status === OrderStatus::Sent && $open->contains(fn (OrderItem $row) => $row->status !== OrderItemStatus::Pending)) {
            $order->status = OrderStatus::InProgress;
            $order->save();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function buildPassTables(array $items, string $scope): array
    {
        $byOrder = [];
        foreach ($items as $item) {
            if (in_array($item['status'] ?? '', ['CANCELLED', 'REJECTED'], true)) {
                continue;
            }
            $byOrder[(string) $item['order_id']][] = $item;
        }

        $tables = [];
        foreach ($byOrder as $orderItems) {
            $order = $this->summarizePassOrder($orderItems);
            if ($scope === 'active' && $order['completed']) {
                continue;
            }
            if ($scope === 'completed' && ! $order['completed']) {
                continue;
            }
            $tableId = (string) $order['table_id'];
            if (! isset($tables[$tableId])) {
                $tables[$tableId] = [
                    'table_id' => $tableId,
                    'table_name' => $order['table_name'],
                    'table_code' => $this->tableCode($order['table_name']),
                    'table_session_id' => $order['table_session_id'],
                    'waiter_name' => $order['waiter_name'],
                    'active_order_count' => 0,
                    'orders' => [],
                ];
            }
            $tables[$tableId]['orders'][] = $order;
            $tables[$tableId]['active_order_count'] = count($tables[$tableId]['orders']);
        }

        return array_values(array_map(function (array $table) {
            usort($table['orders'], function (array $left, array $right) {
                return strcmp((string) ($left['sent_at'] ?? ''), (string) ($right['sent_at'] ?? ''));
            });
            $table['active_order_count'] = count($table['orders']);

            return $table;
        }, $tables));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function summarizePassOrder(array $items): array
    {
        $sample = $items[0];
        $quantity = array_sum(array_column($items, 'quantity'));
        $prepared = array_sum(array_column($items, 'prepared_qty'));
        $served = array_sum(array_column($items, 'served_qty'));
        $toPrepare = array_sum(array_column($items, 'to_prepare_qty'));
        $toRelease = array_sum(array_column($items, 'to_release_qty'));
        $toServe = array_sum(array_column($items, 'to_serve_qty'));
        $mode = (string) ($sample['service_mode'] ?? 'COORDINATED');
        $completed = $quantity > 0 && $served >= $quantity;
        $canConfirmJoint = $mode === 'COORDINATED' && ! $completed && $toPrepare === 0 && ($toRelease + $toServe) > 0;
        $blockReason = null;
        if ($mode === 'COORDINATED' && ! $completed && ! $canConfirmJoint) {
            $blockReason = $quantity < 1
                ? 'La comanda no tiene unidades vigentes.'
                : 'Falta preparación para entregar juntas.';
        }
        if ($mode === 'AS_READY' && ! $completed && $toServe < 1) {
            $blockReason = 'Sin unidades listas para entregar.';
        }

        $statusLabel = 'En preparación';
        if ($completed) {
            $statusLabel = 'Comanda completada';
        } elseif ($mode === 'COORDINATED') {
            $statusLabel = $canConfirmJoint ? 'Lista para entregar' : 'En preparación';
        } elseif ($served > 0) {
            $statusLabel = 'Entrega parcial';
        } elseif ($toServe > 0) {
            $statusLabel = 'Lista para entregar';
        }

        $sentAt = collect($items)->pluck('sent_at')->filter()->sort()->first() ?? $sample['sent_at'] ?? null;

        return [
            'key' => $sample['table_session_id'].':'.$sample['order_id'],
            'order_id' => $sample['order_id'],
            'order_number' => $sample['order_number'],
            'table_id' => $sample['table_id'],
            'table_name' => $sample['table_name'],
            'table_session_id' => $sample['table_session_id'],
            'account_id' => $sample['account_id'],
            'account_label' => $sample['account_label'],
            'waiter_name' => $sample['waiter_name'],
            'service_mode' => $mode,
            'sent_at' => $sentAt,
            'items' => $items,
            'quantity' => $quantity,
            'prepared_qty' => $prepared,
            'served_qty' => $served,
            'to_prepare_qty' => $toPrepare,
            'to_release_qty' => $toRelease,
            'to_serve_qty' => $toServe,
            'completed' => $completed,
            'can_confirm_joint' => $canConfirmJoint,
            'joint_quantity' => $toRelease + $toServe,
            'block_reason' => $blockReason,
            'status_label' => $statusLabel,
        ];
    }

    private function tableCode(string $name): string
    {
        return trim((string) preg_replace('/^Mesa\s+/i', '', $name)) ?: $name;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function buildCoordinateGroups(array $items): array
    {
        $map = [];
        foreach ($items as $item) {
            if (($item['service_mode'] ?? '') !== 'COORDINATED') {
                continue;
            }
            if (($item['to_prepare_qty'] ?? 0) < 1 && ($item['to_release_qty'] ?? 0) < 1) {
                continue;
            }
            $key = $item['table_session_id'].':'.$item['order_id'];
            $map[$key][] = $item;
        }

        $groups = [];
        foreach ($map as $key => $groupItems) {
            $sample = $groupItems[0];
            $prepared = array_sum(array_column($groupItems, 'prepared_qty'));
            $total = array_sum(array_column($groupItems, 'quantity'));
            $released = array_sum(array_column($groupItems, 'released_qty'));
            $complete = $prepared >= $total && $total > 0;
            $groups[] = [
                'key' => $key,
                'table_session_id' => $sample['table_session_id'],
                'order_id' => $sample['order_id'],
                'order_number' => $sample['order_number'],
                'account_id' => $sample['account_id'],
                'table_name' => $sample['table_name'],
                'account_label' => $sample['account_label'],
                'waiter_name' => $sample['waiter_name'],
                'service_course' => $sample['service_course'],
                'service_mode' => 'COORDINATED',
                'items' => $groupItems,
                'ready_count' => $prepared,
                'total' => $total,
                'released_qty' => $released,
                'complete' => $complete,
                'can_release' => $complete && $released < $total,
                'status_label' => $complete ? 'Lista para entregar' : 'En preparación',
            ];
        }

        return $groups;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function buildReadyGroups(array $items): array
    {
        $map = [];
        foreach ($items as $item) {
            if (($item['to_serve_qty'] ?? 0) < 1) {
                continue;
            }
            $key = $item['table_session_id'].':'.$item['order_id'].':'.$item['service_course'];
            $map[$key][] = $item;
        }

        $groups = [];
        foreach ($map as $key => $groupItems) {
            $sample = $groupItems[0];
            $groups[] = [
                'key' => $key,
                'table_id' => $sample['table_id'],
                'table_session_id' => $sample['table_session_id'],
                'order_id' => $sample['order_id'],
                'order_number' => $sample['order_number'],
                'table_name' => $sample['table_name'],
                'account_label' => $sample['account_label'],
                'waiter_name' => $sample['waiter_name'],
                'service_course' => $sample['service_course'],
                'items' => $groupItems,
                'ready_to_serve_at' => collect($groupItems)->pluck('ready_to_serve_at')->filter()->sort()->first()
                    ?? $sample['ready_at']
                    ?? $sample['sent_at'],
                'to_serve_qty' => array_sum(array_column($groupItems, 'to_serve_qty')),
            ];
        }

        return $groups;
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    private function servedHistory(int $page): array
    {
        $page = max(1, $page);
        $perPage = 20;
        $query = OrderItem::query()
            ->with(['order.table', 'order.session.waiter', 'product.category', 'preparationArea', 'modifiers', 'allergens', 'allocations.account', 'servedBy'])
            ->where('served_qty', '>', 0)
            ->orderByDesc('served_at')
            ->orderByDesc('id');
        $total = (clone $query)->count();
        $rows = $query->forPage($page, $perPage)->get()->map(fn (OrderItem $item) => $this->serialize($item))->values();

        return [
            'data' => $rows->all(),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(OrderItem $item): array
    {
        $item->loadMissing([
            'order.table',
            'order.session.waiter',
            'order.waiter',
            'order.account',
            'product.category',
            'preparationArea',
            'modifiers',
            'allergens',
            'allocations.account',
            'cancellationReason',
            'servedBy',
        ]);

        $order = $item->order;
        $session = $order?->session;
        $table = $order?->table;
        $account = $item->allocations->sortByDesc('amount')->first()?->account ?? $order?->account;
        $area = $item->preparationArea;
        $status = $item->status instanceof OrderItemStatus ? $item->status->value : (string) $item->status;
        $quantity = (int) $item->quantity;
        $started = $this->startedQty($item);
        $prepared = (int) $item->prepared_qty;
        $released = (int) $item->released_qty;
        $served = (int) $item->served_qty;

        return [
            'id' => (string) $item->id,
            'order_id' => (string) $item->order_id,
            'order_number' => (string) ($order?->number ?: $order?->order_number ?: $item->order_id),
            'batch_id' => (string) $item->order_id,
            'batch_label' => 'Tanda #'.($order?->number ?: $item->order_id),
            'table_id' => (string) ($order?->table_id ?? ''),
            'table_name' => $table?->displayCode() ?? 'Mesa',
            'table_session_id' => (string) ($order?->table_session_id ?? ''),
            'account_id' => (string) ($account?->id ?? $order?->account_id ?? ''),
            'account_label' => $account?->displayName() ?? 'Cuenta General',
            'waiter_name' => $session?->waiter?->name ?? $order?->waiter?->name ?? '',
            'diner_count' => (int) ($session?->diners_count ?? $account?->diner_count ?? 0),
            'product' => [
                'id' => (string) $item->product_id,
                'name' => $item->product_name,
            ],
            'quantity' => $quantity,
            'started_qty' => $started,
            'prepared_qty' => $prepared,
            'released_qty' => $released,
            'served_qty' => $served,
            'pending_qty' => max(0, $quantity - $started),
            'preparing_qty' => max(0, $started - $prepared),
            'available_qty' => max(0, $prepared - $served),
            'to_prepare_qty' => max(0, $quantity - $prepared),
            'to_release_qty' => max(0, $prepared - $released),
            'to_serve_qty' => max(0, $released - $served),
            'kitchen_version' => (int) $item->kitchen_version,
            'kitchen_area' => [
                'id' => (string) ($area?->id ?? $item->preparation_area_id ?? ''),
                'name' => $area?->name ?? 'Cocina',
                'slug' => $area?->slug ?? '',
                'color' => $this->areaColor($area),
            ],
            'service_course' => $item->service_course ?: self::courseFromCategory($item->product?->category?->name),
            'service_mode' => $this->serviceMode($item),
            'status' => $status,
            'status_label' => $this->statusLabel($item, $status),
            'preparation_time_minutes' => (int) ($item->preparation_time_minutes ?: $area?->target_time_minutes ?: 15),
            'warning_percent' => (int) ($area?->warning_percentage ?: 70),
            'delay_percent' => (int) ($area?->delayed_percentage ?: 100),
            'sent_at' => ApiDate::iso($item->sent_at) ?? ApiDate::iso($order?->sent_at),
            'preparation_started_at' => ApiDate::iso($item->started_at),
            'ready_at' => ApiDate::iso($item->ready_at),
            'ready_to_serve_at' => ApiDate::iso($item->prepared_at),
            'served_at' => ApiDate::iso($item->served_at),
            'cancelled_at' => $status === OrderItemStatus::Rejected->value ? null : ApiDate::iso($item->cancelled_at),
            'rejected_at' => $status === OrderItemStatus::Rejected->value ? ApiDate::iso($item->cancelled_at) : null,
            'modifiers' => $item->modifiers->map(fn ($modifier) => $modifier->modifier_name)->filter()->values(),
            'allergens' => $item->allergens->map(fn ($allergen) => $allergen->allergen_name)->filter()->values(),
            'removed_ingredients' => $item->removed_ingredients ?? [],
            'notes' => $item->notes,
            'cancellation_reason_name' => $status === OrderItemStatus::Cancelled->value
                ? ($item->cancellationReason?->name ?? $item->cancellation_reason)
                : null,
            'rejection_reason_name' => $status === OrderItemStatus::Rejected->value
                ? ($item->cancellationReason?->name ?? $item->cancellation_reason)
                : null,
            'served_by_name' => $item->servedBy?->name,
        ];
    }

    private function serviceMode(OrderItem $item): string
    {
        $mode = strtoupper((string) ($item->service_mode ?: ''));
        if (in_array($mode, ['AS_READY', 'COORDINATED'], true)) {
            return $mode;
        }

        return 'COORDINATED';
    }

    private function statusLabel(OrderItem $item, string $status): string
    {
        if ($this->pendingQty($item) > 0 && $this->preparingQty($item) < 1 && (int) $item->prepared_qty < 1) {
            return 'Pendiente de preparar';
        }
        if ($this->preparingQty($item) > 0) {
            return 'En preparación';
        }
        if ($this->pendingQty($item) > 0) {
            return 'Pendiente de preparar';
        }
        if ($this->toRelease($item) > 0) {
            return 'Preparación completa · Pendiente de liberar';
        }
        if ($this->toServe($item) > 0) {
            return 'Listo para entregar';
        }

        return match ($status) {
            'SERVED' => 'Entregado',
            'CANCELLED' => 'Cancelado',
            'REJECTED' => 'Rechazado',
            default => 'Pendiente de preparar',
        };
    }

    private function areaColor(?PreparationArea $area): string
    {
        if ($area === null) {
            return 'gray';
        }
        $named = strtolower((string) $area->color);
        if (in_array($named, ['red', 'blue', 'green', 'yellow', 'orange', 'purple', 'gray', 'amber'], true)) {
            return $named;
        }

        return match ($area->slug) {
            'cocina-caliente', 'hot' => 'red',
            'cocina-fria', 'cold' => 'blue',
            'barra', 'bar' => 'green',
            'postres' => 'orange',
            default => 'gray',
        };
    }
}
