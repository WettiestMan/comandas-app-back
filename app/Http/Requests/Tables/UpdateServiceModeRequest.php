<?php

namespace App\Http\Requests\Tables;

use App\Http\Requests\Settings\NormalizesSettingsInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceModeRequest extends FormRequest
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
            'service_mode' => ['required', 'string', Rule::in(['AS_READY', 'COORDINATED'])],
        ];
    }
}
