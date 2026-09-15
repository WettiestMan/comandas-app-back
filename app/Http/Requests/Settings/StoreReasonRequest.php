<?php

namespace App\Http\Requests\Settings;

use App\Services\Settings\ReasonSettingsService;
use App\Support\SettingsCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReasonRequest extends FormRequest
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
            'kind' => ['required', Rule::in(SettingsCatalog::REASON_KINDS)],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'requires_note' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kind.required' => 'El tipo de motivo es obligatorio.',
            'code.required' => 'El código es obligatorio.',
            'name.required' => 'El nombre es obligatorio.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $code = $this->string('code')->toString();
            if ($code === '') {
                return;
            }

            $ignoreId = $this->route('reason');
            $ignore = is_string($ignoreId) ? $ignoreId : null;

            if (app(ReasonSettingsService::class)->codeExists($code, $ignore)) {
                $validator->errors()->add('code', 'El código ya está en uso.');
            }
        });
    }
}
