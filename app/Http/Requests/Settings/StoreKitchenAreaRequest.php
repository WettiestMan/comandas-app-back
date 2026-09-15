<?php

namespace App\Http\Requests\Settings;

use App\Models\PreparationArea;
use App\Support\SettingsCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreKitchenAreaRequest extends FormRequest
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
        $area = $this->route('kitchenArea');
        $ignoreId = $area instanceof PreparationArea ? $area->id : null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:100', Rule::unique('preparation_areas', 'slug')->ignore($ignoreId)],
            'color' => ['required', Rule::in(SettingsCatalog::KITCHEN_AREA_COLORS)],
            'target_time_minutes' => ['required', 'integer', 'min:1'],
            'warning_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'delay_percent' => ['required', 'integer', 'min:0', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'slug.unique' => 'El slug ya está en uso.',
            'target_time_minutes.min' => 'El tiempo objetivo debe ser al menos 1 minuto.',
            'warning_percent.max' => 'El porcentaje de alerta debe estar entre 0 y 100.',
            'delay_percent.max' => 'El porcentaje de demora debe estar entre 0 y 200.',
            'color.in' => 'Selecciona un color válido.',
        ];
    }
}
