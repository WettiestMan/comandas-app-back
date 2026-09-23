<?php

namespace App\Http\Resources;

use App\Models\Table;
use App\Models\TableSession;
use App\Services\BillingService;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Table
 */
class TableResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $session = $this->relationLoaded('activeSession') ? $this->activeSession : $this->activeSession()->first();
        $isFree = $session === null;

        $pending = 0.0;
        $waiterName = null;
        $progress = [
            'ready_to_serve_qty' => 0,
            'pending_prep_qty' => 0,
            'waiting_release_qty' => 0,
            'preparing_qty' => 0,
        ];
        if ($session instanceof TableSession) {
            $session->loadMissing(['waiter', 'accounts.allocations.orderItem', 'accounts.payments', 'orders.items']);
            $waiterName = $session->waiter?->name ?? $session->openedByUser?->name;
            $pending = app(BillingService::class)->sessionPendingBalance($session->id);
            $items = $session->relationLoaded('orders')
                ? $session->orders->flatMap(fn ($order) => $order->items)
                : collect();
            $progress = app(\App\Services\KitchenService::class)->sessionQuantities($items);
        }

        return [
            'id' => (string) $this->id,
            'code' => $this->displayCode(),
            'name' => $this->displayName(),
            'capacity' => (int) $this->capacity,
            'status' => $this->status?->value ?? $this->status,
            'is_active' => (bool) $this->is_active,
            'occupied_since' => $isFree ? null : ApiDate::iso($session->opened_at),
            'diner_count' => $isFree ? null : (int) $session->diners_count,
            'waiter_name' => $isFree ? null : $waiterName,
            'waiter_id' => $isFree ? null : ($session->waiter_id ? (string) $session->waiter_id : null),
            'current_session_id' => $isFree ? null : (string) $session->id,
            'pending_balance' => $isFree ? 0 : $pending,
            'ready_to_serve_qty' => $isFree ? 0 : $progress['ready_to_serve_qty'],
            'pending_prep_qty' => $isFree ? 0 : $progress['pending_prep_qty'],
            'waiting_release_qty' => $isFree ? 0 : $progress['waiting_release_qty'],
            'preparing_qty' => $isFree ? 0 : $progress['preparing_qty'],
        ];
    }
}
