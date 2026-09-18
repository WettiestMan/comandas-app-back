<?php

namespace App\Http\Requests\Orders;

use App\Http\Requests\Settings\NormalizesSettingsInput;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderItemRequest extends FormRequest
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
            'quantity' => ['sometimes', 'integer', 'min:1'],
            'modifiers' => ['sometimes', 'array'],
            'removed_ingredients' => ['sometimes', 'array'],
            'allergen_ids' => ['sometimes', 'array'],
            'allergen_acknowledged' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'account_id' => ['sometimes'],
        ];
    }
}
