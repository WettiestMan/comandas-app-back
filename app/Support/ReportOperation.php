<?php

namespace App\Support;

use App\Enums\AccountStatus;
use App\Enums\SaleStatus;
use App\Models\Account;
use App\Models\AccountItemAllocation;
use App\Models\Payment;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ReportOperation
{
    /**
     * @param  Collection<int, Payment>  $payments
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $saleId,
        public readonly string $saleNumber,
        public readonly ?string $accountId,
        public readonly ?string $sessionId,
        public readonly ?string $tableId,
        public readonly string $accountName,
        public readonly string $tableName,
        public readonly string $status,
        public readonly string $statusLabel,
        public readonly CarbonImmutable $recognizedAt,
        public readonly float $subtotal,
        public readonly float $taxAmount,
        public readonly float $discountAmount,
        public readonly float $total,
        public readonly Collection $payments,
    ) {}

    public static function fromSale(Sale $sale): self
    {
        $recognized = CarbonImmutable::parse($sale->closed_at ?? $sale->created_at);

        return new self(
            id: (string) $sale->id,
            saleId: (string) $sale->id,
            saleNumber: (string) $sale->sale_number,
            accountId: $sale->account_id ? (string) $sale->account_id : null,
            sessionId: $sale->table_session_id ? (string) $sale->table_session_id : null,
            tableId: $sale->session?->table_id ? (string) $sale->session->table_id : null,
            accountName: $sale->account?->displayName() ?: 'Cuenta',
            tableName: $sale->session?->table?->displayCode() ?: 'Mesa',
            status: $sale->status?->value ?? (string) $sale->status,
            statusLabel: $sale->status === SaleStatus::Closed ? 'Cerrada' : 'Abierta',
            recognizedAt: $recognized,
            subtotal: Money::round((float) $sale->subtotal),
            taxAmount: Money::round((float) $sale->tax_amount),
            discountAmount: Money::round((float) $sale->discount_amount),
            total: Money::round((float) $sale->total),
            payments: $sale->payments,
        );
    }

    public static function fromPaidAccount(Account $account): self
    {
        $payments = $account->payments;
        $allocated = Money::round((float) AccountItemAllocation::query()->where('account_id', $account->id)->sum('amount'));
        $collected = Money::round((float) $payments->sum(fn (Payment $payment) => (float) $payment->amount));
        $total = $allocated > 0 ? $allocated : $collected;
        $recognized = CarbonImmutable::parse($account->closed_at ?? $payments->max('created_at') ?? $account->created_at);

        return new self(
            id: 'account-'.$account->id,
            saleId: null,
            saleNumber: $account->displayName() ?: ('Cuenta '.$account->id),
            accountId: (string) $account->id,
            sessionId: $account->table_session_id ? (string) $account->table_session_id : null,
            tableId: $account->session?->table_id ? (string) $account->session->table_id : null,
            accountName: $account->displayName() ?: 'Cuenta',
            tableName: $account->session?->table?->displayCode() ?: 'Mesa',
            status: $account->status === AccountStatus::Paid ? SaleStatus::Closed->value : SaleStatus::Open->value,
            statusLabel: $account->status === AccountStatus::Paid ? 'Cerrada' : 'Abierta',
            recognizedAt: $recognized,
            subtotal: $total,
            taxAmount: 0,
            discountAmount: 0,
            total: $total,
            payments: $payments,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(ReportPeriod $period, CarbonImmutable $cutoff): array
    {
        $collected = Money::round($this->payments
            ->filter(fn (Payment $payment) => $payment->created_at !== null && $payment->created_at->lte($cutoff))
            ->sum(fn (Payment $payment) => (float) $payment->amount));

        return [
            'id' => $this->id,
            'sale_number' => $this->saleNumber,
            'account_id' => $this->accountId,
            'account_name' => $this->accountName,
            'session_id' => $this->sessionId,
            'table_id' => $this->tableId,
            'table_name' => $this->tableName,
            'status' => $this->status,
            'status_label' => $this->statusLabel,
            'recognized_at' => $this->recognizedAt->timezone($period->timezone)->toIso8601String(),
            'subtotal' => $this->subtotal,
            'tax_amount' => $this->taxAmount,
            'discount_amount' => $this->discountAmount,
            'total' => $this->total,
            'collected' => $collected,
            'balance' => max(0, Money::subtract($this->total, $collected)),
        ];
    }
}
