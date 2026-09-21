<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class RegisterWasteRequest extends FormRequest
{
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
            'origin' => ['required', 'in:STOCK,PREPARATION'],
            'ingredient_id' => ['required_if:origin,STOCK', 'nullable', 'exists:ingredients,id'],
            'source_movement_id' => ['required_if:origin,PREPARATION', 'nullable', 'exists:inventory_movements,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'waste_reason_id' => ['required', 'exists:waste_reasons,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }
}
