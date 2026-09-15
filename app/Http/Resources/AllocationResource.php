<?php

namespace App\Http\Resources;

use App\Models\AccountItemAllocation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AccountItemAllocation
 */
class AllocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'account_id' => (string) $this->account_id,
            'order_item_id' => (string) $this->order_item_id,
            'quantity' => (float) $this->quantity,
            'amount' => (float) $this->amount,
        ];
    }
}
