<?php

namespace App\Http\Requests\Inventory;

use App\Enums\InventoryReceiptOrigin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterReceiptRequest extends FormRequest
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
            'origin' => ['required', Rule::enum(InventoryReceiptOrigin::class)],
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'document_reference' => ['required', 'string', 'max:80'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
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
            'origin.required' => 'Selecciona el origen del ingreso.',
            'supplier_id.required' => 'El proveedor es obligatorio.',
            'document_reference.required' => 'La referencia de recepción es obligatoria.',
            'quantity.gt' => 'La cantidad recibida debe ser mayor que cero.',
            'unit_cost.min' => 'El costo unitario no puede ser negativo.',
            'idempotency_key.required' => 'Falta la clave de idempotencia.',
        ];
    }
}
