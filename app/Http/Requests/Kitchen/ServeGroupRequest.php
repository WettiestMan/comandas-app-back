<?php

namespace App\Http\Requests\Kitchen;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ServeGroupRequest extends FormRequest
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
            'ids' => ['sometimes', 'array', 'min:1'],
            'ids.*' => ['required'],
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.id' => ['required_with:items'],
            'items.*.quantity' => ['sometimes', 'integer', 'min:1'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:80'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('ids') && ! $this->filled('items')) {
                $validator->errors()->add('ids', 'Selecciona al menos un producto para entregar.');
            }
        });
    }
}
