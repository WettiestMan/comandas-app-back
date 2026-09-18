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
            'account_id' => ['required'],
            'service_course' => ['required', 'string'],
        ];
    }
}
