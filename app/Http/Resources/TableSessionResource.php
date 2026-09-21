<?php

namespace App\Http\Resources;

use App\Models\TableSession;
use App\Services\BillingService;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TableSession
 */
class TableSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['waiter', 'openedByUser', 'orders']);

        return [
            'id' => (string) $this->id,
            'table_id' => (string) $this->table_id,
            'waiter_id' => $this->waiter_id ? (string) $this->waiter_id : (string) $this->opened_by,
            'waiter_name' => $this->waiter?->name ?? $this->openedByUser?->name,
            'diner_count' => (int) $this->diners_count,
            'notes' => $this->notes ?? '',
            'service_mode' => $this->service_mode ?: 'COORDINATED',
            'opened_at' => ApiDate::iso($this->opened_at),
            'closed_at' => ApiDate::iso($this->closed_at),
            'status' => $this->status?->value ?? $this->status,
            'command_count' => $this->orders->filter(fn ($order) => $order->status?->value !== 'DRAFT')->count(),
            'consumed_total' => app(BillingService::class)->sessionConsumedTotal($this->id),
        ];
    }
}
