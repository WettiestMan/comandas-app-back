<?php

namespace App\Http\Requests\Settings;

use App\Support\SettingsCatalog;
use App\Support\SettingsInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        SettingsInput::mergeCamelCase($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(SettingsCatalog::SUPPLY_CATEGORIES)],
            'unit' => ['required', Rule::in(SettingsCatalog::SUPPLY_UNITS)],
            'current_stock' => ['required', 'numeric', 'min:0'],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'avg_cost' => ['required', 'numeric', 'min:0'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'warehouse_id.exists' => 'El almacén no existe.',
            'current_stock.min' => 'El stock debe ser mayor o igual a 0.',
            'min_stock.min' => 'El stock mínimo debe ser mayor o igual a 0.',
            'avg_cost.min' => 'El costo promedio debe ser mayor o igual a 0.',
        ];
    }
}
