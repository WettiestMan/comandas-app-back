<?php

namespace App\Http\Requests\Kitchen;

use App\Http\Requests\Settings\NormalizesSettingsInput;
use Illuminate\Foundation\Http\FormRequest;

class KitchenQuantityRequest extends FormRequest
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
            'version' => ['sometimes', 'integer', 'min:0'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:80'],
            'reason_id' => ['sometimes', 'nullable'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
