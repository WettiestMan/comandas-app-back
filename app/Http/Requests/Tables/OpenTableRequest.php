<?php

namespace App\Http\Requests\Tables;

use App\Http\Requests\Settings\NormalizesSettingsInput;
use App\Models\Table;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OpenTableRequest extends FormRequest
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
            'diner_count' => ['required', 'integer', 'min:1'],
            'waiter_id' => ['required'],
            'waiter_name' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'service_mode' => ['nullable', 'string', 'in:AS_READY,COORDINATED'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'diner_count.required' => 'Indica al menos 1 comensal.',
            'diner_count.min' => 'Indica al menos 1 comensal.',
            'waiter_id.required' => 'Selecciona un mesero.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $table = $this->route('table');
            if ($table instanceof Table && $this->integer('diner_count') > $table->capacity) {
                $validator->errors()->add('diner_count', 'La cantidad de comensales supera la capacidad de la mesa.');
            }
        });
    }
}
