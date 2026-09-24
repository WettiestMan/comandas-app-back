<?php

namespace App\Http\Requests\Settings;

use App\Models\Product;
use App\Support\SettingsCatalog;
use App\Support\SettingsInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDishRequest extends FormRequest
{
    use NormalizesSettingsInput;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $dish = $this->route('dish');
        $ignoreId = $dish instanceof Product ? $dish->id : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($ignoreId)->whereNull('deleted_at')],
            'category' => ['required', Rule::in(SettingsCatalog::DISH_CATEGORIES)],
            'kitchen_area_id' => ['required', 'exists:preparation_areas,id'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'cost' => ['required', 'numeric', 'min:0'],
            'time_minutes' => ['required', 'integer', 'min:1'],
            'sku' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string'],
            'modifiers' => ['nullable', 'array'],
            'modifiers.*' => [Rule::in(SettingsCatalog::DISH_MODIFIERS)],
            'allergens' => ['nullable', 'array'],
            'allergens.*' => [Rule::in(SettingsCatalog::DISH_ALLERGENS)],
            'recipe_items' => ['sometimes', 'array'],
            'recipe_items.*.supply_id' => ['required', 'distinct', 'exists:ingredients,id'],
            'recipe_items.*.quantity' => ['required', 'numeric', 'min:0.001'],
        ];
    }

    protected function prepareForValidation(): void
    {
        SettingsInput::mergeCamelCase($this);

        $items = $this->input('recipe_items', $this->input('recipeItems'));
        if (! is_array($items)) {
            return;
        }

        $this->merge([
            'recipe_items' => array_map(static function (mixed $item): mixed {
                if (! is_array($item)) {
                    return $item;
                }

                return [
                    'supply_id' => $item['supply_id'] ?? $item['supplyId'] ?? null,
                    'quantity' => $item['quantity'] ?? null,
                ];
            }, $items),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'category.in' => 'Selecciona una categoría válida.',
            'kitchen_area_id.exists' => 'El área de cocina no existe.',
            'sale_price.min' => 'El precio de venta debe ser mayor o igual a 0.',
            'cost.min' => 'El costo debe ser mayor o igual a 0.',
            'time_minutes.min' => 'El tiempo de preparación debe ser al menos 1 minuto.',
            'slug.unique' => 'El slug ya está en uso.',
            'sku.unique' => 'El SKU ya está en uso.',
        ];
    }
}
