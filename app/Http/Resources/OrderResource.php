<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['items.modifiers', 'items.allergens', 'items.allocations', 'items.preparationArea', 'items.product', 'items.cancellationReason']);

        return [
            'id' => (string) $this->id,
            'number' => (int) ($this->number ?: $this->id),
            'session_id' => (string) $this->table_session_id,
            'table_id' => (string) $this->table_id,
            'status' => $this->status?->value ?? $this->status,
            'notes' => $this->notes ?? '',
            'service_mode' => $this->service_mode ?: null,
            'created_at' => ApiDate::iso($this->created_at),
            'sent_at' => ApiDate::iso($this->sent_at),
            'items' => OrderItemResource::collection($this->items)->resolve(),
        ];
    }
}
