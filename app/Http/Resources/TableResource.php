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
        if ($session instanceof TableSession) {
            $session->loadMissing(['waiter', 'accounts.allocations.orderItem', 'accounts.payments']);
            $waiterName = $session->waiter?->name ?? $session->openedByUser?->name;
            $pending = app(BillingService::class)->sessionPendingBalance($session->id);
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
            'current_session_id' => $isFree ? null : (string) $session->id,
            'pending_balance' => $isFree ? 0 : $pending,
        ];
    }
}
