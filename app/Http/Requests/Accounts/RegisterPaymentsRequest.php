<?php

namespace App\Http\Requests\Accounts;

use Illuminate\Foundation\Http\FormRequest;

class RegisterPaymentsRequest extends FormRequest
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
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.payment_method_id' => ['required'],
            'lines.*.amount' => ['required', 'numeric', 'min:0.01'],
            'lines.*.received_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.reference' => ['nullable', 'string'],
        ];
    }
}
