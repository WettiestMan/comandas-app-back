<?php

namespace App\Services\Settings;

use App\Models\Allergen;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Support\CorrelativeCode;
use App\Support\ModifierCatalog;
use App\Support\UniqueSlug;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DishSettingsService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function paginate(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $pageSize = max(1, (int) ($filters['page_size'] ?? 8));
        $sortBy = $this->sortColumn((string) ($filters['sort_by'] ?? 'name'));
        $sortDir = ($filters['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $query = Product::query()
            ->with(['category', 'allergens', 'modifierGroups', 'recipe.items'])
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $builder->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', $search)
                        ->orWhere('sku', 'like', $search)
                        ->orWhere('description', 'like', $search);
                });
            })
            ->when(filled($filters['category'] ?? null), function ($builder) use ($filters): void {
                $builder->whereHas('category', fn ($category) => $category->where('name', $filters['category']));
            })
            ->when(filled($filters['kitchen_area_id'] ?? null), function ($builder) use ($filters): void {
                $builder->where('preparation_area_id', $filters['kitchen_area_id']);
            })
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id');

        /** @var LengthAwarePaginator<int, Product> $paginator */
        $paginator = $query->paginate($pageSize, ['*'], 'page', $page);

        return [
            'items' => collect($paginator->items())->map(fn (Product $product) => $this->payload($product))->values()->all(),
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
    public function create(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $product = Product::query()->create($this->attributes($payload));
            $this->syncRelations($product, $payload);

            return $this->payload($product->fresh(['category', 'allergens', 'modifierGroups', 'recipe.items']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function update(Product $product, array $payload): array
    {
        return DB::transaction(function () use ($product, $payload): array {
            $product->fill($this->attributes($payload, $product->id))->save();
            $this->syncRelations($product, $payload);

            return $this->payload($product->fresh(['category', 'allergens', 'modifierGroups', 'recipe.items']));
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function duplicate(Product $product): array
    {
        return DB::transaction(function () use ($product): array {
            $product->load(['allergens', 'modifierGroups', 'recipe.items', 'category']);

            $copy = $product->replicate(['slug', 'sku']);
            $copy->name = $product->name;
            $copy->slug = UniqueSlug::copy($product->slug ?: $product->name, function (string $slug): bool {
                return Product::withTrashed()->where('slug', $slug)->exists();
            });
            $copy->sku = CorrelativeCode::nextSku($product->category?->name ?? '');
            $copy->save();

            $copy->modifierGroups()->sync($product->modifierGroups->pluck('id')->all());
            $copy->allergens()->sync($product->allergens->pluck('id')->all());

            if ($product->recipe) {
                $recipe = $product->recipe->replicate();
                $recipe->product_id = $copy->id;
                $recipe->save();

                foreach ($product->recipe->items as $item) {
                    $recipeItem = $item->replicate();
                    $recipeItem->recipe_id = $recipe->id;
                    $recipeItem->save();
                }
            }

            return $this->payload($copy->fresh(['category', 'allergens', 'modifierGroups', 'recipe.items']));
        });
    }

    public function delete(Product $product): void
    {
        $product->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Product $product): array
    {
        $product->loadMissing(['category', 'allergens', 'modifierGroups', 'recipe.items']);

        return [
            'id' => (string) $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'category' => $product->category?->name ?? '',
            'kitchen_area_id' => (string) $product->preparation_area_id,
            'sale_price' => (float) $product->price,
            'cost' => (float) $product->cost,
            'time_minutes' => (int) $product->preparation_time_minutes,
            'sku' => $product->sku,
            'description' => $product->description,
            'modifiers' => $product->modifierGroups
                ->map(fn (ModifierGroup $group) => $group->dish_modifier_name ?: $group->name)
                ->values()
                ->all(),
            'allergens' => $product->allergens->map(fn (Allergen $allergen) => $allergen->name)->values()->all(),
            'recipe_item_count' => (int) ($product->recipe?->items->count() ?? 0),
            'recipe_items' => ($product->recipe?->items ?? collect())
                ->map(fn (RecipeItem $item) => [
                    'id' => (string) $item->id,
                    'supply_id' => (string) $item->ingredient_id,
                    'quantity' => (float) $item->quantity,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function attributes(array $payload, ?int $ignoreId = null): array
    {
        $category = $this->categoryByName($payload['category']);

        return [
            'category_id' => $category->id,
            'preparation_area_id' => $payload['kitchen_area_id'],
            'name' => $payload['name'],
            'slug' => $this->resolveSlug($payload['slug'] ?? null, $payload['name'], $ignoreId),
            'sku' => $ignoreId
                ? Product::query()->where('id', $ignoreId)->value('sku')
                : CorrelativeCode::nextSku($payload['category']),
            'description' => $payload['description'] ?? null,
            'price' => $payload['sale_price'],
            'cost' => $payload['cost'] ?? 0,
            'preparation_time_minutes' => $payload['time_minutes'],
            'is_active' => true,
            'is_available' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncRelations(Product $product, array $payload): void
    {
        $modifierIds = collect($payload['modifiers'] ?? [])
            ->map(fn (string $name) => $this->modifierGroupByName($name)->id)
            ->all();
        $allergenIds = collect($payload['allergens'] ?? [])
            ->map(fn (string $name) => $this->allergenByName($name)->id)
            ->all();

        $product->modifierGroups()->sync($modifierIds);
        $product->allergens()->sync($allergenIds);
        $this->syncRecipe($product, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncRecipe(Product $product, array $payload): void
    {
        if (! array_key_exists('recipe_items', $payload)) {
            return;
        }

        $items = collect($payload['recipe_items'] ?? []);
        $recipe = $product->recipe;

        if ($items->isEmpty()) {
            $recipe?->items()->delete();

            return;
        }

        if (! $recipe instanceof Recipe) {
            $recipe = Recipe::query()->create([
                'product_id' => $product->id,
                'yield_quantity' => 1,
                'is_active' => true,
            ]);
        }

        $recipe->items()->delete();

        foreach ($items as $item) {
            $ingredient = Ingredient::query()->findOrFail($item['supply_id']);
            $recipe->items()->create([
                'ingredient_id' => $ingredient->id,
                'quantity' => $item['quantity'],
                'unit_id' => $ingredient->unit_id,
            ]);
        }
    }

    private function categoryByName(string $name): Category
    {
        return Category::query()->firstOrCreate(
            ['name' => $name],
            [
                'slug' => UniqueSlug::make($name, fn (string $slug) => Category::withTrashed()->where('slug', $slug)->exists()),
                'short_name' => $name,
                'is_active' => true,
            ],
        );
    }

    private function modifierGroupByName(string $name): ModifierGroup
    {
        $group = ModifierGroup::query()
            ->where(function ($query) use ($name): void {
                $query->where('dish_modifier_name', $name)->orWhere('name', $name);
            })
            ->first();

        if ($group instanceof ModifierGroup) {
            return ModifierCatalog::ensure($group);
        }

        $created = ModifierGroup::query()->create([
            'name' => $name,
            'dish_modifier_name' => $name,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        return ModifierCatalog::ensure($created);
    }

    private function allergenByName(string $name): Allergen
    {
        return Allergen::query()->firstOrCreate(
            ['name' => $name],
            [
                'code' => strtoupper(Str::slug($name, '_')),
                'contains_label' => $name,
                'is_active' => true,
            ],
        );
    }

    private function resolveSlug(?string $slug, string $name, ?int $ignoreId = null): string
    {
        $source = filled($slug) ? $slug : $name;

        return UniqueSlug::make($source, function (string $candidate) use ($ignoreId): bool {
            $query = Product::withTrashed()->where('slug', $candidate);
            if ($ignoreId !== null) {
                $query->where('id', '!=', $ignoreId);
            }

            return $query->exists();
        });
    }

    private function sortColumn(string $sortBy): string
    {
        return match ($sortBy) {
            'sale_price', 'salePrice' => 'price',
            'time_minutes', 'timeMinutes' => 'preparation_time_minutes',
            'cost' => 'cost',
            'sku' => 'sku',
            default => 'name',
        };
    }
}
