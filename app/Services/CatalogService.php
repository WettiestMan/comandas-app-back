<?php

namespace App\Services;

use App\Enums\ModifierSelectionType;
use App\Models\Allergen;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\PreparationArea;
use App\Models\Product;
use App\Support\ModifierCatalog;

class CatalogService
{
    /**
     * @return array<string, mixed>
     */
    public function operationalCatalog(): array
    {
        $products = Product::query()
            ->with(['category', 'preparationArea', 'allergens', 'modifierGroups'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $categoryIds = $products->pluck('category_id')->filter()->unique();
        $groupIds = $products->flatMap(fn (Product $product) => $product->modifierGroups->pluck('id'))->unique();

        $categories = Category::query()
            ->whereIn('id', $categoryIds)
            ->orderBy('sort_order')
            ->get();

        $modifierGroups = ModifierGroup::query()
            ->whereIn('id', $groupIds)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (ModifierGroup $group) => ModifierCatalog::ensure($group));

        return [
            'products' => $products->map(fn (Product $product) => [
                'id' => (string) $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'price' => (float) $product->price,
                'category_id' => (string) $product->category_id,
                'category_name' => $product->category?->name,
                'kitchen_area_id' => (string) $product->preparation_area_id,
                'kitchen_area_name' => $product->preparationArea?->name,
                'kitchen_area_color' => $this->areaColor($product->preparationArea),
                'image_url' => $product->image,
                'available' => (bool) $product->is_available,
                'time_minutes' => (int) $product->preparation_time_minutes,
                'allergen_ids' => $product->allergens->map(fn (Allergen $allergen) => (string) $allergen->id)->values(),
                'modifier_group_ids' => $product->modifierGroups->map(fn (ModifierGroup $group) => (string) $group->id)->values(),
            ])->values(),
            'categories' => $categories->map(fn (Category $category) => [
                'id' => (string) $category->id,
                'name' => $category->name,
                'short_name' => $category->short_name ?: $category->name,
            ])->values(),
            'modifier_groups' => $modifierGroups->map(fn (ModifierGroup $group) => [
                'id' => (string) $group->id,
                'name' => $group->name,
                'dish_modifier_name' => $group->dish_modifier_name ?: $group->name,
                'selection' => $this->selection($group->selection_type),
                'required' => (bool) $group->is_required,
                'options' => $group->modifiers->map(fn ($modifier) => [
                    'id' => (string) $modifier->id,
                    'name' => $modifier->name,
                    'price_delta' => (float) $modifier->price_adjustment,
                ])->values(),
            ])->values(),
            'allergens' => Allergen::query()->where('is_active', true)->orderBy('sort_order')->get()->map(fn (Allergen $allergen) => [
                'id' => (string) $allergen->id,
                'code' => $allergen->code ?: strtoupper((string) $allergen->id),
                'name' => $allergen->name,
                'contains_label' => $allergen->contains_label ?: $allergen->name,
            ])->values(),
            'kitchen_areas' => PreparationArea::query()->where('is_active', true)->orderBy('sort_order')->get()->map(fn (PreparationArea $area) => [
                'id' => (string) $area->id,
                'name' => $area->name,
                'color' => $this->areaColor($area),
                'target_time_minutes' => (int) ($area->target_time_minutes ?: 15),
            ])->values(),
        ];
    }

    private function selection(?ModifierSelectionType $type): string
    {
        return $type?->toContract() ?? 'single';
    }

    private function areaColor(?PreparationArea $area): string
    {
        if ($area === null) {
            return 'gray';
        }

        $named = strtolower((string) $area->color);
        if (in_array($named, ['red', 'blue', 'green', 'yellow', 'orange', 'purple', 'gray', 'amber'], true)) {
            return $named;
        }

        return match ($area->slug) {
            'cocina-caliente', 'hot' => 'red',
            'cocina-fria', 'cold' => 'blue',
            'barra', 'bar' => 'green',
            default => 'gray',
        };
    }
}
