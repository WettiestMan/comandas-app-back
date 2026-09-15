<?php

namespace App\Http\Resources;

use App\Models\Payment;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing('paymentMethod');

        return [
            'id' => (string) $this->id,
            'account_id' => (string) $this->account_id,
            'payment_method_id' => $this->payment_method_id ? (string) $this->payment_method_id : null,
            'payment_method_name' => $this->paymentMethod?->name,
            'amount' => (float) $this->amount,
            'received_amount' => (float) ($this->received_amount ?? $this->amount),
            'change_amount' => (float) ($this->change_amount ?? 0),
            'reference' => $this->reference,
            'created_at' => ApiDate::iso($this->created_at),
        ];
    }
}
