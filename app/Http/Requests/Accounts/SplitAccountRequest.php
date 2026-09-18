<?php

namespace App\Http\Requests\Accounts;

use App\Enums\SplitStrategy;
use App\Http\Requests\Settings\NormalizesSettingsInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SplitAccountRequest extends FormRequest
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
            'strategy' => ['required', Rule::enum(SplitStrategy::class)],
            'targets' => ['required_unless:strategy,'.SplitStrategy::EqualParts->value, 'array'],
            'targets.*.account_id' => ['nullable'],
            'targets.*.name' => ['nullable', 'string'],
            'targets.*.diner_count' => ['nullable', 'integer', 'min:1'],
            'targets.*.amount' => ['nullable', 'numeric', 'min:0.01'],
            'targets.*.allocations' => ['nullable', 'array'],
            'targets.*.allocations.*.order_item_id' => ['required_with:targets.*.allocations', 'integer'],
            'targets.*.allocations.*.quantity' => ['nullable', 'numeric'],
            'targets.*.allocations.*.amount' => ['nullable', 'numeric'],
            'parts' => ['required_if:strategy,'.SplitStrategy::EqualParts->value, 'integer', 'min:2'],
        ];
    }
}
