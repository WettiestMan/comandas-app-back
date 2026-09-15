<?php

namespace App\Http\Resources;

use App\Enums\OrderItemStatus;
use App\Models\OrderItem;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderItem
 */
class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['modifiers', 'allergens', 'allocations', 'preparationArea', 'product', 'cancellationReason']);

        $accountId = $this->allocations
            ->sortByDesc('amount')
            ->first()?->account_id;

        $area = $this->preparationArea;

        return [
            'id' => (string) $this->id,
            'order_id' => (string) $this->order_id,
            'account_id' => $accountId ? (string) $accountId : null,
            'product_id' => (string) $this->product_id,
            'product_name' => $this->product_name,
            'product_image_url' => $this->product?->image,
            'kitchen_area_id' => (string) $this->preparation_area_id,
            'kitchen_area_name' => $area?->name,
            'kitchen_area_color' => $this->areaColor($area?->slug, $area?->color),
            'unit_price' => (float) $this->unit_price,
            'quantity' => (int) $this->quantity,
            'line_total' => (float) $this->total,
            'modifiers' => $this->modifiers->map(fn ($modifier) => [
                'group_id' => (string) $modifier->modifier_group_id,
                'group_name' => $modifier->modifier_group_name,
                'option_id' => (string) $modifier->modifier_id,
                'option_name' => $modifier->modifier_name,
                'price_delta' => (float) $modifier->price_adjustment,
            ])->values(),
            'removed_ingredients' => $this->removed_ingredients ?? [],
            'allergen_ids' => $this->allergens->map(fn ($allergen) => (string) $allergen->allergen_id)->values(),
            'allergen_warning' => (bool) $this->allergen_warning,
            'allergen_acknowledged' => (bool) $this->allergen_acknowledged,
            'notes' => $this->notes ?? '',
            'status' => $this->status instanceof OrderItemStatus ? $this->status->value : $this->status,
            'sent_at' => ApiDate::iso($this->sent_at),
            'started_at' => ApiDate::iso($this->started_at),
            'ready_at' => ApiDate::iso($this->ready_at),
            'served_at' => ApiDate::iso($this->served_at),
            'cancelled_at' => ApiDate::iso($this->cancelled_at),
            'cancellation_reason_id' => $this->cancellation_reason_id ? (string) $this->cancellation_reason_id : null,
            'cancellation_reason_name' => $this->cancellationReason?->name,
            'cancellation_note' => $this->cancellation_note,
        ];
    }

    private function areaColor(?string $slug, ?string $color): string
    {
        $named = strtolower((string) $color);
        if (in_array($named, ['red', 'blue', 'green', 'yellow', 'orange', 'purple', 'gray'], true)) {
            return $named;
        }

        return match ($slug) {
            'cocina-caliente', 'hot' => 'red',
            'cocina-fria', 'cold' => 'blue',
            'barra', 'bar' => 'green',
            default => 'gray',
        };
    }
}
