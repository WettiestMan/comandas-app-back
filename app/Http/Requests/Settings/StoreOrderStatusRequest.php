<?php

namespace App\Http\Requests\Settings;

use App\Support\SettingsCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderStatusRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:150'],
            'color' => ['required', Rule::in(SettingsCatalog::ORDER_STATUS_COLORS)],
            'is_visible' => ['required', 'boolean'],
            'flow_order' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'color.in' => 'Selecciona un color válido.',
        ];
    }
}
