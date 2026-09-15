<?php

namespace App\Services\Settings;

use App\Exceptions\BusinessConflictException;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\IngredientCategory;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InventorySettingsService
{
    public function __construct(private RestaurantSettingsService $restaurants) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function warehouses(): array
    {
        return Warehouse::query()
            ->withCount('ingredients')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Warehouse $warehouse) => $this->warehousePayload($warehouse))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createWarehouse(array $payload): array
    {
        $branch = $this->requireBranch();

        $warehouse = Warehouse::query()->create([
            'branch_id' => $branch->id,
            'code' => $this->uniqueWarehouseCode($payload['name']),
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'type' => $payload['type'],
            'is_active' => true,
        ]);

        return $this->warehousePayload($warehouse);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateWarehouse(Warehouse $warehouse, array $payload): array
    {
        $warehouse->fill([
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'type' => $payload['type'],
        ])->save();

        return $this->warehousePayload($warehouse->fresh()->loadCount('ingredients'));
    }

    public function deleteWarehouse(Warehouse $warehouse): void
    {
        if ($warehouse->ingredients()->exists() || $warehouse->stocks()->exists()) {
            throw new BusinessConflictException('No se puede eliminar: hay insumos asociados a este almacén.');
        }

        $warehouse->delete();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginateSupplies(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $pageSize = max(1, (int) ($filters['page_size'] ?? 10));
        $sortBy = $this->supplySortColumn((string) ($filters['sort_by'] ?? 'name'));
        $sortDir = ($filters['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $query = Ingredient::query()
            ->with(['category', 'unit', 'warehouse'])
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $builder->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', $search)->orWhere('code', 'like', $search);
                });
            })
            ->when(filled($filters['category'] ?? null), function ($builder) use ($filters): void {
                $builder->whereHas('category', fn ($category) => $category->where('name', $filters['category']));
            })
            ->when(filled($filters['warehouse_id'] ?? null), function ($builder) use ($filters): void {
                $builder->where('warehouse_id', $filters['warehouse_id']);
            })
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id');

        /** @var LengthAwarePaginator<int, Ingredient> $paginator */
        $paginator = $query->paginate($pageSize, ['*'], 'page', $page);

        return [
            'items' => collect($paginator->items())->map(fn (Ingredient $ingredient) => $this->supplyPayload($ingredient))->values()->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'page_size' => $paginator->perPage(),
            'total_pages' => $paginator->lastPage(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createSupply(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $ingredient = Ingredient::query()->create($this->supplyAttributes($payload));
            $this->syncStock($ingredient);

            return $this->supplyPayload($ingredient->fresh(['category', 'unit']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateSupply(Ingredient $ingredient, array $payload): array
    {
        return DB::transaction(function () use ($ingredient, $payload): array {
            $ingredient->fill($this->supplyAttributes($payload))->save();
            $this->syncStock($ingredient);

            return $this->supplyPayload($ingredient->fresh(['category', 'unit']));
        });
    }

    public function deleteSupply(Ingredient $ingredient): void
    {
        $ingredient->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function warehousePayload(Warehouse $warehouse): array
    {
        $itemCount = $warehouse->ingredients_count ?? $warehouse->ingredients()->count();

        return [
            'id' => (string) $warehouse->id,
            'name' => $warehouse->name,
            'description' => $warehouse->description,
            'type' => $warehouse->type,
            'item_count' => (int) $itemCount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function supplyPayload(Ingredient $ingredient): array
    {
        $ingredient->loadMissing(['category', 'unit']);

        return [
            'id' => (string) $ingredient->id,
            'code' => $ingredient->code,
            'name' => $ingredient->name,
            'category' => $ingredient->category?->name ?? '',
            'unit' => $ingredient->unit?->abbreviation ?? 'und',
            'current_stock' => (float) $ingredient->stock_current,
            'min_stock' => (float) $ingredient->stock_minimum,
            'avg_cost' => (float) $ingredient->average_cost,
            'warehouse_id' => $ingredient->warehouse_id !== null ? (string) $ingredient->warehouse_id : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function supplyAttributes(array $payload): array
    {
        return [
            'ingredient_category_id' => $this->categoryByName($payload['category'])->id,
            'unit_id' => $this->unitByAbbreviation($payload['unit'])->id,
            'warehouse_id' => $payload['warehouse_id'],
            'code' => strtoupper((string) $payload['code']),
            'name' => $payload['name'],
            'stock_current' => $payload['current_stock'],
            'stock_minimum' => $payload['min_stock'],
            'average_cost' => $payload['avg_cost'],
            'is_active' => true,
            'last_stock_update' => now(),
        ];
    }

    private function syncStock(Ingredient $ingredient): void
    {
        if ($ingredient->warehouse_id === null) {
            return;
        }

        WarehouseStock::query()->updateOrCreate(
            [
                'warehouse_id' => $ingredient->warehouse_id,
                'ingredient_id' => $ingredient->id,
            ],
            [
                'stock_current' => $ingredient->stock_current,
                'stock_minimum' => $ingredient->stock_minimum,
            ],
        );
    }

    private function categoryByName(string $name): IngredientCategory
    {
        return IngredientCategory::query()->firstOrCreate(
            ['name' => $name],
            ['is_active' => true, 'sort_order' => 0],
        );
    }

    private function unitByAbbreviation(string $abbreviation): Unit
    {
        $unit = Unit::query()->where('abbreviation', $abbreviation)->first();
        if ($unit instanceof Unit) {
            return $unit;
        }

        $names = ['kg' => 'Kilogramo', 'L' => 'Litro', 'und' => 'Unidad'];

        return Unit::query()->create([
            'name' => $names[$abbreviation] ?? $abbreviation,
            'abbreviation' => $abbreviation,
            'type' => $abbreviation === 'L' ? 'volume' : ($abbreviation === 'kg' ? 'weight' : 'unit'),
            'conversion_factor' => 1,
        ]);
    }

    private function requireBranch(): Branch
    {
        $branch = $this->restaurants->primaryBranch();
        if ($branch instanceof Branch) {
            return $branch;
        }

        throw new BusinessConflictException('Registra una sede antes de crear almacenes.');
    }

    private function uniqueWarehouseCode(string $name): string
    {
        $base = strtoupper(Str::slug($name, '_')) ?: 'ALM';
        $candidate = $base;
        $suffix = 2;
        while (Warehouse::query()->where('code', $candidate)->exists()) {
            $candidate = $base.'_'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    private function supplySortColumn(string $sortBy): string
    {
        return match ($sortBy) {
            'code' => 'code',
            'current_stock', 'currentStock' => 'stock_current',
            'min_stock', 'minStock' => 'stock_minimum',
            'avg_cost', 'avgCost' => 'average_cost',
            default => 'name',
        };
    }
}
