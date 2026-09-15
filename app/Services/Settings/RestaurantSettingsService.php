<?php

namespace App\Services\Settings;

use App\Exceptions\BusinessConflictException;
use App\Models\Branch;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RestaurantSettingsService
{
    /**
     * @return array<string, mixed>
     */
    public function restaurant(): array
    {
        return $this->restaurantPayload($this->currentRestaurant());
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateRestaurant(array $payload): array
    {
        $restaurant = $this->currentRestaurant();
        $restaurant->fill([
            'commercial_name' => $payload['commercial_name'],
            'legal_name' => $payload['legal_name'],
            'tax_id' => $payload['tax_id'],
            'phone' => $payload['phone'],
            'email' => $payload['email'],
            'address' => $payload['address'],
            'currency' => $payload['currency'],
            'currency_symbol' => $payload['currency_symbol'],
            'timezone' => $payload['timezone'],
            'service_charge_percentage' => $payload['service_charge_percent'],
            'service_charge_enabled' => (bool) $payload['apply_service_charge_to_all_accounts'],
        ])->save();

        return $this->restaurantPayload($restaurant->fresh());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function branches(): array
    {
        return $this->branchQuery()
            ->get()
            ->map(fn (Branch $branch) => $this->branchPayload($branch))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createBranch(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $restaurant = $this->currentRestaurant();
            $isPrimary = (bool) ($payload['is_primary'] ?? false);

            if ($isPrimary) {
                $this->clearPrimary($restaurant->id);
            } elseif (! Branch::query()->where('restaurant_id', $restaurant->id)->where('is_main', true)->exists()) {
                $isPrimary = true;
            }

            $branch = Branch::query()->create([
                'restaurant_id' => $restaurant->id,
                'code' => $this->uniqueBranchCode($payload['name']),
                'name' => $payload['name'],
                'address' => $payload['address'] ?? null,
                'is_main' => $isPrimary,
                'is_active' => true,
            ]);

            return $this->branchPayload($branch->loadCount(['zones', 'warehouses']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateBranch(Branch $branch, array $payload): array
    {
        return DB::transaction(function () use ($branch, $payload): array {
            $isPrimary = (bool) ($payload['is_primary'] ?? false);

            if ($isPrimary) {
                $this->clearPrimary($branch->restaurant_id, $branch->id);
            } elseif ($branch->is_main) {
                $otherPrimary = Branch::query()
                    ->where('restaurant_id', $branch->restaurant_id)
                    ->where('id', '!=', $branch->id)
                    ->where('is_main', true)
                    ->exists();

                if (! $otherPrimary) {
                    throw new BusinessConflictException('Debe existir al menos una sede principal.');
                }
            }

            $branch->fill([
                'name' => $payload['name'],
                'address' => $payload['address'] ?? null,
                'is_main' => $isPrimary,
            ])->save();

            return $this->branchPayload($branch->fresh()->loadCount(['zones', 'warehouses']));
        });
    }

    public function deleteBranch(Branch $branch): void
    {
        $siblings = Branch::query()->where('restaurant_id', $branch->restaurant_id)->count();
        if ($siblings <= 1) {
            throw new BusinessConflictException('No se puede eliminar: el restaurante debe conservar al menos una sede.');
        }

        if ($branch->is_main) {
            throw new BusinessConflictException('No se puede eliminar la única sede principal.');
        }

        $branch->delete();
    }

    public function currentRestaurant(): Restaurant
    {
        $restaurant = Restaurant::query()->orderBy('id')->first();
        if ($restaurant instanceof Restaurant) {
            return $restaurant;
        }

        return Restaurant::query()->create([
            'commercial_name' => '',
            'legal_name' => '',
            'tax_id' => '',
            'phone' => '',
            'email' => '',
            'address' => '',
            'currency' => 'PEN',
            'currency_symbol' => 'S/',
            'timezone' => 'America/Lima',
            'service_charge_percentage' => 0,
            'service_charge_enabled' => false,
            'is_active' => true,
        ]);
    }

    public function primaryBranch(): ?Branch
    {
        $restaurant = Restaurant::query()->orderBy('id')->first();
        if (! $restaurant instanceof Restaurant) {
            return null;
        }

        return Branch::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function restaurantPayload(Restaurant $restaurant): array
    {
        return [
            'id' => (string) $restaurant->id,
            'commercial_name' => $restaurant->commercial_name,
            'legal_name' => $restaurant->legal_name,
            'tax_id' => $restaurant->tax_id,
            'phone' => $restaurant->phone,
            'email' => $restaurant->email,
            'address' => $restaurant->address,
            'currency' => $restaurant->currency,
            'currency_symbol' => $restaurant->currency_symbol,
            'timezone' => $restaurant->timezone,
            'service_charge_percent' => (float) $restaurant->service_charge_percentage,
            'apply_service_charge_to_all_accounts' => (bool) $restaurant->service_charge_enabled,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function branchPayload(Branch $branch): array
    {
        $zoneCount = $branch->zones_count ?? $branch->zones()->count();
        $warehouseCount = $branch->warehouses_count ?? $branch->warehouses()->count();

        return [
            'id' => (string) $branch->id,
            'name' => $branch->name,
            'address' => $branch->address,
            'is_primary' => (bool) $branch->is_main,
            'zone_count' => (int) $zoneCount,
            'warehouse_count' => (int) $warehouseCount,
        ];
    }

    /**
     * @return Builder<Branch>
     */
    private function branchQuery()
    {
        return Branch::query()
            ->withCount(['zones', 'warehouses'])
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->orderBy('id');
    }

    private function clearPrimary(int $restaurantId, ?int $exceptId = null): void
    {
        $query = Branch::query()->where('restaurant_id', $restaurantId);
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }
        $query->update(['is_main' => false]);
    }

    private function uniqueBranchCode(string $name): string
    {
        $base = strtoupper(Str::slug($name, '_')) ?: 'SEDE';
        $candidate = $base;
        $suffix = 2;

        while (Branch::query()->where('code', $candidate)->exists()) {
            $candidate = $base.'_'.$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
