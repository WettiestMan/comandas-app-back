<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;

class ReportFilterRequest extends FormRequest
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
            'preset' => ['nullable', 'in:today,yesterday,last_7_days,this_month,custom'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'compare' => ['nullable', 'boolean'],
            'payment_scope' => ['nullable', 'in:selected_sales,received_in_period'],
            'payment_method_id' => ['nullable'],
            'category_id' => ['nullable'],
            'product_id' => ['nullable'],
            'area_id' => ['nullable'],
            'origin' => ['nullable', 'in:STOCK,PREPARATION'],
            'waste_reason_id' => ['nullable'],
            'ingredient_id' => ['nullable'],
            'user_id' => ['nullable'],
            'over_target' => ['nullable', 'boolean'],
            'bucket' => ['nullable', 'string', 'max:32'],
            'search' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', 'in:quantity,amount'],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
