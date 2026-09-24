<?php

namespace App\Services\Settings;

use App\Exceptions\BusinessConflictException;
use App\Models\PreparationArea;
use App\Support\KitchenAreaColor;
use App\Support\UniqueSlug;
use Illuminate\Support\Str;

class KitchenAreaSettingsService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return PreparationArea::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (PreparationArea $area) => $this->payload($area))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function create(array $payload): array
    {
        $maxOrder = (int) PreparationArea::query()->max('sort_order');

        $area = PreparationArea::query()->create([
            'name' => $payload['name'],
            'slug' => $this->resolveSlug($payload['slug'] ?? null, $payload['name']),
            'color' => $payload['color'],
            'target_time_minutes' => $payload['target_time_minutes'],
            'warning_percentage' => $payload['warning_percent'],
            'delayed_percentage' => $payload['delay_percent'],
            'is_active' => true,
            'sort_order' => $maxOrder + 1,
        ]);

        return $this->payload($area);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function update(PreparationArea $area, array $payload): array
    {
        $area->fill([
            'name' => $payload['name'],
            'slug' => $this->resolveSlug($payload['slug'] ?? null, $payload['name'], $area->id),
            'color' => $payload['color'],
            'target_time_minutes' => $payload['target_time_minutes'],
            'warning_percentage' => $payload['warning_percent'],
            'delayed_percentage' => $payload['delay_percent'],
        ])->save();

        return $this->payload($area->fresh());
    }

    public function delete(PreparationArea $area): void
    {
        if ($area->products()->exists()) {
            throw new BusinessConflictException('No se puede eliminar: hay platos asociados a esta área.');
        }

        $area->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(PreparationArea $area): array
    {
        return [
            'id' => (string) $area->id,
            'name' => $area->name,
            'slug' => $area->slug,
            'color' => KitchenAreaColor::toContract($area->color, $area->slug),
            'target_time_minutes' => (int) ($area->target_time_minutes ?: 15),
            'warning_percent' => (int) ($area->warning_percentage ?: 70),
            'delay_percent' => (int) ($area->delayed_percentage ?: 100),
        ];
    }

    private function resolveSlug(?string $slug, string $name, ?int $ignoreId = null): string
    {
        $source = filled($slug) ? $slug : $name;

        return UniqueSlug::make($source, function (string $candidate) use ($ignoreId): bool {
            $query = PreparationArea::query()->where('slug', $candidate);
            if ($ignoreId !== null) {
                $query->where('id', '!=', $ignoreId);
            }

            return $query->exists();
        }, Str::slug($name) ?: 'area');
    }
}
