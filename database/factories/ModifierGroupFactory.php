<?php

namespace Database\Factories;

use App\Enums\ModifierSelectionType;
use App\Models\ModifierGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModifierGroup>
 */
class ModifierGroupFactory extends Factory
{
    protected $model = ModifierGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Término',
            'dish_modifier_name' => 'Término de Cocción',
            'selection_type' => ModifierSelectionType::Single,
            'is_required' => true,
            'min_selections' => 1,
            'max_selections' => 1,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
