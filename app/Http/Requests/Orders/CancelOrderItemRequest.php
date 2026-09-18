<?php

namespace App\Http\Requests\Orders;

use App\Http\Requests\Settings\NormalizesSettingsInput;
use Illuminate\Foundation\Http\FormRequest;

class CancelOrderItemRequest extends FormRequest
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
            'reason_id' => ['required'],
            'note' => ['nullable', 'string'],
        ];
    }
}
