<?php

namespace App\Http\Requests\Settings;

use App\Models\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReorderOrderStatusesRequest extends FormRequest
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
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $ids = collect($this->input('ids', []))->map(fn ($id) => (string) $id)->all();
            $existing = OrderStatus::query()->pluck('id')->map(fn ($id) => (string) $id)->all();
            sort($ids);
            $sortedExisting = $existing;
            sort($sortedExisting);

            if ($ids !== $sortedExisting) {
                $validator->errors()->add('ids', 'La lista debe incluir todos los estados de pedido.');
            }
        });
    }
}
