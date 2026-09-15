<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRestaurantRequest extends FormRequest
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
            'commercial_name' => ['required', 'string', 'max:255'],
            'legal_name' => ['required', 'string', 'max:255'],
            'tax_id' => ['required', 'string', 'min:8', 'max:30'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', 'max:10'],
            'currency_symbol' => ['required', 'string', 'max:10'],
            'timezone' => ['required', 'string', 'max:100'],
            'service_charge_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'apply_service_charge_to_all_accounts' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'commercial_name.required' => 'El nombre comercial es obligatorio.',
            'legal_name.required' => 'La razón social es obligatoria.',
            'tax_id.required' => 'Ingresa un RUC / ID fiscal válido.',
            'tax_id.min' => 'Ingresa un RUC / ID fiscal válido.',
            'phone.required' => 'El teléfono es obligatorio.',
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'Ingresa un correo válido.',
            'address.required' => 'La dirección es obligatoria.',
            'currency.required' => 'La moneda es obligatoria.',
            'currency_symbol.required' => 'El símbolo de moneda es obligatorio.',
            'timezone.required' => 'La zona horaria es obligatoria.',
            'service_charge_percent.min' => 'El cargo por servicio debe estar entre 0 y 100.',
            'service_charge_percent.max' => 'El cargo por servicio debe estar entre 0 y 100.',
        ];
    }
}
