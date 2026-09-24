<?php

namespace App\Http\Resources;

use App\Models\Account;
use App\Services\BillingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Account
 */
class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['session', 'assignedDiners', 'allocations.orderItem', 'payments']);
        $totals = app(BillingService::class)->totalsFor($this->resource);

        return [
            'id' => (string) $this->id,
            'session_id' => (string) $this->table_session_id,
            'table_id' => (string) $this->session->table_id,
            'name' => $this->displayName(),
            'diner_count' => (int) $this->diner_count,
            'assigned_diner_ids' => $this->assignedDiners->map(fn ($diner) => (string) $diner->id)->values(),
            'status' => $this->status?->value ?? $this->status,
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'service_charge' => $totals['service_charge'],
            'total' => $totals['total'],
            'paid_amount' => $totals['paid_amount'],
            'pending_balance' => $totals['pending_balance'],
            'is_general' => (bool) $this->is_general,
        ];
    }
}
