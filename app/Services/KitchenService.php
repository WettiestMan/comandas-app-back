<?php

namespace App\Services;

use App\Enums\KitchenTicketStatus;
use App\Enums\OrderItemStatus;
use App\Enums\TableSessionStatus;
use App\Exceptions\BusinessConflictException;
use App\Models\CancellationReason;
use App\Models\OrderItem;
use App\Models\PreparationArea;
use App\Support\ApiDate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class KitchenService
{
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

        $pending = $items->where('status', 'PENDING')->count();
        $preparing = $items->where('status', 'IN_PREPARATION')->count();
        $ready = $items->whereIn('status', ['READY', 'WAITING_COORDINATION', 'READY_TO_SERVE'])->count();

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
        $items = collect($this->board()['items'])
            ->whereIn('status', ['READY', 'WAITING_COORDINATION', 'READY_TO_SERVE', 'IN_PREPARATION', 'PENDING'])
            ->values();

        if ($course && $course !== 'all') {
            $items = $items->where('service_course', $course)->values();
        }

        return ['items' => $items->all()];
    }

    /**
     * @return array<string, mixed>
     */
    public function dispatch(): array
    {
        $items = collect($this->board()['items'])
            ->whereIn('status', ['READY_TO_SERVE', 'SERVED'])
            ->values();

        return ['items' => $items->all()];
    }

    /**
     * @return array<string, mixed>
     */
    public function start(OrderItem $item): array
    {
        return DB::transaction(function () use ($item) {
            $item = $this->lockItem($item);
            if ($item->status !== OrderItemStatus::Pending) {
                throw new BusinessConflictException('Solo se puede iniciar un plato pendiente.');
            }
            $item->status = OrderItemStatus::InPreparation;
            $item->started_at = now();
            $item->save();
            $this->syncTicket($item, KitchenTicketStatus::InPreparation);

            return $this->serialize($this->fresh($item));
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function ready(OrderItem $item): array
    {
        return DB::transaction(function () use ($item) {
            $item = $this->lockItem($item);
            if ($item->status !== OrderItemStatus::InPreparation) {
                throw new BusinessConflictException('Solo se puede marcar listo un plato en preparación.');
            }
            $item->status = OrderItemStatus::Ready;
            $item->ready_at = now();
            $item->save();

            $next = $this->statusAfterReady($item);
            if ($next !== OrderItemStatus::Ready) {
                $item->status = $next;
                if ($next === OrderItemStatus::ReadyToServe) {
                    $item->prepared_at = $item->prepared_at ?? now();
                }
                $item->save();
            }

            $this->syncTicket(
                $item,
                $item->status === OrderItemStatus::ReadyToServe
                    ? KitchenTicketStatus::Ready
                    : KitchenTicketStatus::Ready,
            );

            return $this->serialize($this->fresh($item));
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function release(OrderItem $item): array
    {
        return DB::transaction(function () use ($item) {
            $item = $this->lockItem($item);
            if (! in_array($item->status, [OrderItemStatus::Ready, OrderItemStatus::WaitingCoordination], true)) {
                throw new BusinessConflictException('El plato no está esperando coordinación.');
            }
            $item->status = OrderItemStatus::ReadyToServe;
            $item->ready_at = $item->ready_at ?? now();
            $item->prepared_at = now();
            $item->save();
            $this->syncTicket($item, KitchenTicketStatus::Ready);

            return $this->serialize($this->fresh($item));
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function releaseGroup(string $tableSessionId, string $accountId, string $serviceCourse): array
    {
        $items = $this->activeItems()->get()->filter(function (OrderItem $item) use ($tableSessionId, $accountId, $serviceCourse) {
            $serialized = $this->serialize($item);

            return $serialized['table_session_id'] === (string) $tableSessionId
                && $serialized['account_id'] === (string) $accountId
                && $serialized['service_course'] === $serviceCourse
                && in_array($item->status, [OrderItemStatus::Ready, OrderItemStatus::WaitingCoordination], true);
        });

        return $items->map(fn (OrderItem $item) => $this->release($item))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function serve(OrderItem $item): array
    {
        return DB::transaction(function () use ($item) {
            $item = $this->lockItem($item);
            $allowed = [OrderItemStatus::Ready, OrderItemStatus::ReadyToServe, OrderItemStatus::WaitingCoordination];
            if (! in_array($item->status, $allowed, true)) {
                throw new BusinessConflictException('El plato aún no está listo para servir.');
            }
            $item->status = OrderItemStatus::Served;
            $item->served_at = now();
            $item->save();
            $this->syncTicket($item, KitchenTicketStatus::Completed);

            return $this->serialize($this->fresh($item));
        });
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<array<string, mixed>>
     */
    public function serveGroup(array $ids): array
    {
        return collect($ids)->map(function ($id) {
            $item = OrderItem::query()->find($id);
            if ($item === null) {
                throw new NotFoundHttpException('El producto no existe.');
            }

            return $this->serve($item);
        })->all();
    }

    /**
     * @param  array{reason_id: int|string, note?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function cancel(OrderItem $item, array $payload): array
    {
        return $this->closeWithReason($item, $payload, OrderItemStatus::Cancelled);
    }

    /**
     * @param  array{reason_id: int|string, note?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function reject(OrderItem $item, array $payload): array
    {
        return $this->closeWithReason($item, $payload, OrderItemStatus::Rejected);
    }

    /**
     * @return array<string, mixed>
     */
    public function history(OrderItem $item): array
    {
        $serialized = $this->serialize($this->fresh($item));

        return ['item' => $serialized];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<OrderItem>
     */
    private function activeItems()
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

    private function statusAfterReady(OrderItem $item): OrderItemStatus
    {
        $mode = $this->serviceMode($item);
        if ($mode === 'AS_READY') {
            return OrderItemStatus::ReadyToServe;
        }

        $peers = $this->activeItems()->get()->filter(function (OrderItem $peer) use ($item) {
            $a = $this->serialize($peer);
            $b = $this->serialize($item);

            return $a['table_session_id'] === $b['table_session_id']
                && $a['account_id'] === $b['account_id']
                && $a['service_course'] === $b['service_course']
                && ! in_array($peer->status, [OrderItemStatus::Cancelled, OrderItemStatus::Rejected, OrderItemStatus::Served], true);
        });

        $complete = $peers->every(function (OrderItem $peer) use ($item) {
            if ($peer->id === $item->id) {
                return true;
            }

            return in_array($peer->status, [
                OrderItemStatus::Ready,
                OrderItemStatus::WaitingCoordination,
                OrderItemStatus::ReadyToServe,
            ], true);
        });

        return $complete ? OrderItemStatus::ReadyToServe : OrderItemStatus::WaitingCoordination;
    }

    /**
     * @param  array{reason_id: int|string, note?: string|null}  $payload
     * @return array<string, mixed>
     */
    private function closeWithReason(OrderItem $item, array $payload, OrderItemStatus $status): array
    {
        return DB::transaction(function () use ($item, $payload, $status) {
            $item = $this->lockItem($item);
            if (! in_array($item->status, [OrderItemStatus::Pending, OrderItemStatus::InPreparation], true)) {
                throw new BusinessConflictException('Solo se puede cancelar o rechazar un plato pendiente o en preparación.');
            }
            $reason = CancellationReason::query()->where('is_active', true)->find($payload['reason_id']);
            if ($reason === null) {
                throw new NotFoundHttpException('El motivo no existe.');
            }
            $item->status = $status;
            $item->cancelled_at = now();
            $item->cancellation_reason_id = $reason->id;
            $item->cancellation_reason = $reason->name;
            $item->cancellation_note = $payload['note'] ?? null;
            $item->save();
            $this->syncTicket($item, KitchenTicketStatus::Cancelled);

            return $this->serialize($this->fresh($item));
        });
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
            $ticketItem->completed_at = now();
        }
        $ticketItem->save();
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
        ]);

        $order = $item->order;
        $session = $order?->session;
        $table = $order?->table;
        $account = $item->allocations->sortByDesc('amount')->first()?->account ?? $order?->account;
        $area = $item->preparationArea;
        $status = $item->status instanceof OrderItemStatus ? $item->status->value : (string) $item->status;

        return [
            'id' => (string) $item->id,
            'order_id' => (string) $item->order_id,
            'order_number' => (string) ($order?->number ?: $order?->order_number ?: $item->order_id),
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
            'quantity' => (int) $item->quantity,
            'kitchen_area' => [
                'id' => (string) ($area?->id ?? $item->preparation_area_id ?? ''),
                'name' => $area?->name ?? 'Cocina',
                'slug' => $area?->slug ?? '',
                'color' => $this->areaColor($area),
            ],
            'service_course' => $this->courseFromCategory($item->product?->category?->name),
            'service_mode' => $this->serviceMode($item),
            'status' => $status,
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
        ];
    }

    private function serviceMode(OrderItem $item): string
    {
        return 'COORDINATED';
    }

    private function courseFromCategory(?string $category): string
    {
        return match ($category) {
            'Entradas y Piques', 'Entradas' => 'STARTER',
            'Platos Fuertes / Fondos', 'Fondos' => 'MAIN',
            'Postres' => 'DESSERT',
            'Bebidas y Coctelería', 'Bebidas' => 'DRINK',
            default => 'OTHER',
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
