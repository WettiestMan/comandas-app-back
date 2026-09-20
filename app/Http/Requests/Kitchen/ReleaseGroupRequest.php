<?php

namespace App\Http\Requests\Kitchen;

use App\Http\Requests\Settings\NormalizesSettingsInput;
use Illuminate\Foundation\Http\FormRequest;

class ReleaseGroupRequest extends FormRequest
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
            'table_session_id' => ['required'],
            'order_id' => ['sometimes', 'nullable'],
            'account_id' => ['sometimes', 'nullable'],
            'service_course' => ['sometimes', 'nullable', 'string'],
            'partial' => ['sometimes', 'boolean'],
            'reason_id' => ['sometimes', 'nullable'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:80'],
            'items' => ['sometimes', 'array'],
            'items.*.id' => ['required_with:items'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
        ];
    }
}
