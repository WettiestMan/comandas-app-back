<?php

namespace App\Http\Requests\Settings;

use App\Models\PaymentMethod;
use App\Support\SettingsInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        SettingsInput::mergeCamelCase($this);
        if ($this->filled('code')) {
            $this->merge(['code' => strtoupper((string) $this->input('code'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $method = $this->route('paymentMethod');
        $ignoreId = $method instanceof PaymentMethod ? $method->id : null;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('payment_methods', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'requires_reference' => ['required', 'boolean'],
            'allows_change' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'El código es obligatorio.',
            'code.unique' => 'El código ya está en uso.',
            'name.required' => 'El nombre es obligatorio.',
        ];
    }
}
