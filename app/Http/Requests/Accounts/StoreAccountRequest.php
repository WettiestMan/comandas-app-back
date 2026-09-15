<?php

namespace App\Http\Requests\Accounts;

use Illuminate\Foundation\Http\FormRequest;

class StoreAccountRequest extends FormRequest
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
            'session_id' => ['required'],
            'name' => ['required', 'string', 'max:150'],
            'diner_count' => ['required', 'integer', 'min:1'],
            'assigned_diner_ids' => ['nullable', 'array'],
        ];
    }
}
