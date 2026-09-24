<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTaxRequest extends FormRequest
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
            'igv_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'include_tax_in_prices' => ['required', 'boolean'],
            'invoice_prefix' => ['required', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'igv_percent.min' => 'El IGV debe estar entre 0 y 100.',
            'igv_percent.max' => 'El IGV debe estar entre 0 y 100.',
            'invoice_prefix.required' => 'El prefijo de comprobante es obligatorio.',
        ];
    }
}
