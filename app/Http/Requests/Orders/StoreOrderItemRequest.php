<?php

namespace App\Http\Requests\Orders;

use App\Http\Requests\Settings\NormalizesSettingsInput;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderItemRequest extends FormRequest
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
            'account_id' => ['required'],
            'product_id' => ['required'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'modifiers' => ['nullable', 'array'],
            'modifiers.*.group_id' => ['nullable'],
            'modifiers.*.option_id' => ['required_with:modifiers'],
            'removed_ingredients' => ['nullable', 'array'],
            'allergen_ids' => ['nullable', 'array'],
            'allergen_acknowledged' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
