<?php

namespace App\Support;

use App\Enums\ModifierSelectionType;
use App\Models\Modifier;
use App\Models\ModifierGroup;

final class ModifierCatalog
{
    /**
     * Default selectable options for the dish-settings modifier names.
     *
     * @return array<string, array{selection: ModifierSelectionType, required: bool, options: list<array{name: string, price: float}>}>
     */
    public static function defaults(): array
    {
        return [
            'Término de Cocción' => [
                'selection' => ModifierSelectionType::Single,
                'required' => true,
                'options' => [
                    ['name' => '1/2', 'price' => 0],
                    ['name' => '3/4', 'price' => 0],
                    ['name' => 'Bien cocido', 'price' => 0],
                ],
            ],
            'Acompañamiento Extra' => [
                'selection' => ModifierSelectionType::Multiple,
                'required' => false,
                'options' => [
                    ['name' => 'Papas', 'price' => 0],
                    ['name' => 'Arroz', 'price' => 0],
                    ['name' => 'Ensalada', 'price' => 4],
                ],
            ],
            'Restricciones de Ingredientes' => [
                'selection' => ModifierSelectionType::Multiple,
                'required' => false,
                'options' => [
                    ['name' => 'Sin cebolla', 'price' => 0],
                    ['name' => 'Sin tomate', 'price' => 0],
                    ['name' => 'Sin culantro', 'price' => 0],
                ],
            ],
            'Nivel de Picante' => [
                'selection' => ModifierSelectionType::Single,
                'required' => false,
                'options' => [
                    ['name' => 'Suave', 'price' => 0],
                    ['name' => 'Medio', 'price' => 0],
                    ['name' => 'Picante', 'price' => 0],
                ],
            ],
        ];
    }

    public static function ensure(ModifierGroup $group): ModifierGroup
    {
        $spec = self::specFor($group);
        if ($spec === null) {
            return self::withActiveModifiers($group);
        }

        $group->fill([
            'selection_type' => $spec['selection'],
            'is_required' => $spec['required'],
        ]);
        if ($group->isDirty()) {
            $group->save();
        }

        if ($group->modifiers()->exists()) {
            return self::withActiveModifiers($group);
        }

        foreach ($spec['options'] as $index => $option) {
            Modifier::query()->firstOrCreate(
                [
                    'modifier_group_id' => $group->id,
                    'name' => $option['name'],
                ],
                [
                    'price_adjustment' => $option['price'],
                    'is_active' => true,
                    'sort_order' => $index,
                ],
            );
        }

        return self::withActiveModifiers($group);
    }

    /**
     * @return array{selection: ModifierSelectionType, required: bool, options: list<array{name: string, price: float}>}|null
     */
    private static function specFor(ModifierGroup $group): ?array
    {
        $defaults = self::defaults();
        $dishName = $group->dish_modifier_name ?: $group->name;

        return $defaults[$dishName] ?? $defaults[$group->name] ?? null;
    }

    private static function withActiveModifiers(ModifierGroup $group): ModifierGroup
    {
        $group->load(['modifiers' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')]);

        return $group;
    }
}
