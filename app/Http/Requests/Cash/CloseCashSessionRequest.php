<?php

namespace App\Http\Requests\Cash;

use Illuminate\Foundation\Http\FormRequest;

class CloseCashSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'counted_breakdown' => ['required', 'array', 'min:1'],
            'counted_breakdown.*' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }
}
