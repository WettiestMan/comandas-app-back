<?php

namespace App\Services\Settings;

use App\Models\OrderStatus;
use Illuminate\Support\Facades\DB;

class OrderStatusSettingsService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return OrderStatus::query()
            ->orderBy('flow_order')
            ->orderBy('id')
            ->get()
            ->map(fn (OrderStatus $status) => $this->payload($status))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function create(array $payload): array
    {
        $flowOrder = isset($payload['flow_order'])
            ? (int) $payload['flow_order']
            : ((int) OrderStatus::query()->max('flow_order')) + 1;

        $status = OrderStatus::query()->create([
            'name' => $payload['name'],
            'color' => $payload['color'],
            'flow_order' => max(1, $flowOrder),
            'is_visible' => (bool) ($payload['is_visible'] ?? true),
        ]);

        return $this->payload($status);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function update(OrderStatus $status, array $payload): array
    {
        $status->fill([
            'name' => $payload['name'],
            'color' => $payload['color'],
            'is_visible' => (bool) ($payload['is_visible'] ?? $status->is_visible),
        ]);

        if (array_key_exists('flow_order', $payload) && $payload['flow_order'] !== null) {
            $status->flow_order = (int) $payload['flow_order'];
        }

        $status->save();

        return $this->payload($status->fresh());
    }

    public function delete(OrderStatus $status): void
    {
        $status->delete();
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<array<string, mixed>>
     */
    public function reorder(array $ids): array
    {
        return DB::transaction(function () use ($ids): array {
            foreach ($ids as $index => $id) {
                OrderStatus::query()->where('id', $id)->update(['flow_order' => $index + 1]);
            }

            return $this->list();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(OrderStatus $status): array
    {
        return [
            'id' => (string) $status->id,
            'name' => $status->name,
            'color' => $status->color,
            'flow_order' => (int) $status->flow_order,
            'is_visible' => (bool) $status->is_visible,
        ];
    }
}
