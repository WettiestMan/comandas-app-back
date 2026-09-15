<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFloorTableRequest extends FormRequest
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
        $table = $this->route('floorTable');
        $ignoreId = is_object($table) ? $table->id : null;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('tables', 'number')->ignore($ignoreId)],
            'zone_id' => ['required', 'exists:restaurant_zones,id'],
            'seats' => ['required', 'integer', 'min:1'],
            'shape' => ['required', Rule::in(['square', 'round'])],
            'pos_x' => ['nullable', 'integer'],
            'pos_y' => ['nullable', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
