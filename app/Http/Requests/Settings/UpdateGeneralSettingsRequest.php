<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGeneralSettingsRequest extends FormRequest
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
            'system_online' => ['required', 'boolean'],
            'auto_print_kitchen_tickets' => ['required', 'boolean'],
            'require_waiter_confirmation' => ['required', 'boolean'],
            'allow_negative_stock' => ['required', 'boolean'],
            'default_prep_time_minutes' => ['required', 'integer', 'min:1'],
            'default_service_mode' => ['sometimes', 'string', 'in:AS_READY,COORDINATED'],
            'allow_change_service_mode_on_open' => ['sometimes', 'boolean'],
        ];
    }
}
