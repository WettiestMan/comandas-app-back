<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class RegisterAdjustmentRequest extends FormRequest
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
            'occurred_on' => InventoryMovementDateRules::occurredOn(),
            'ingredient_id' => ['required', 'exists:ingredients,id'],
            'expected_stock' => ['required', 'numeric'],
            'counted_quantity' => ['required', 'numeric', 'min:0'],
            'adjustment_reason_id' => ['required', 'exists:adjustment_reasons,id'],
            'document_reference' => ['required', 'string', 'max:80'],
            'justification' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ingredient_id.required' => 'Selecciona un insumo.',
            'counted_quantity.min' => 'La cantidad contada no puede ser negativa.',
            'adjustment_reason_id.required' => 'Selecciona el motivo del ajuste.',
            'document_reference.required' => 'La referencia del conteo es obligatoria.',
            'justification.required' => 'La justificación es obligatoria.',
            'idempotency_key.required' => 'Falta la clave de idempotencia.',
        ];
    }
}
