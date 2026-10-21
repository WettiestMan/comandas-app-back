<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\OrderItemStatus;
use App\Enums\SaleStatus;
use App\Models\Account;
use App\Models\CashSession;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleSequence;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public const DEFAULT_SERIE = 'V001';

    public const BACKFILL_NOTE = 'backfill:paid-account-without-sale';

    public function __construct(private BillingService $billing) {}

    /**
     * Create sale rows for paid (or partially paid) accounts that never got a comprobante.
     */
    public function backfillMissingFromPaidAccounts(): int
    {
        return (int) DB::transaction(function () {
            $accounts = Account::query()
                ->with(['payments', 'session', 'allocations.orderItem'])
                ->whereIn('status', [AccountStatus::Paid->value, AccountStatus::PartiallyPaid->value])
                ->whereDoesntHave('sale')
                ->orderBy('id')
                ->get();

            $created = 0;
            foreach ($accounts as $account) {
                if ($this->backfillAccount($account)) {
                    $created++;
                }
            }

            return $created;
        });
    }

    public function revertBackfill(): int
    {
        return (int) DB::transaction(function () {
            $ids = Sale::query()->where('notes', self::BACKFILL_NOTE)->pluck('id');
            if ($ids->isEmpty()) {
                return 0;
            }

            Payment::query()->whereIn('sale_id', $ids)->update(['sale_id' => null]);
            SaleItem::query()->whereIn('sale_id', $ids)->delete();
            $deleted = Sale::query()->whereIn('id', $ids)->delete();

            return (int) $deleted;
        });
    }

    /**
     * @param  array{subtotal: float, tax_amount: float, total: float}  $totals
     */
    public function syncForAccount(Account $account, array $totals, CashSession $cashSession): Sale
    {
        $sale = Sale::query()
            ->where('account_id', $account->id)
            ->lockForUpdate()
            ->first();

        if ($sale === null) {
            $sale = Sale::query()->create([
                'account_id' => $account->id,
                'table_session_id' => $account->table_session_id,
                'user_id' => Auth::id(),
                'cash_session_id' => $cashSession->id,
                'sale_number' => $this->nextNumber(),
                'subtotal' => $totals['subtotal'],
                'tax_amount' => $totals['tax_amount'],
                'discount_amount' => 0,
                'total' => $totals['total'],
                'status' => SaleStatus::Open,
            ]);

            $this->syncItems($sale, $account);

            return $sale;
        }

        $sale->fill([
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'total' => $totals['total'],
        ]);
        $sale->save();

        if ($sale->items()->doesntExist()) {
            $this->syncItems($sale, $account);
        }

        return $sale;
    }

    public function closeIfPaid(Sale $sale, Account $account): Sale
    {
        if ($account->status !== AccountStatus::Paid) {
            return $sale;
        }

        $sale->status = SaleStatus::Closed;
        $sale->closed_at = $sale->closed_at ?? now();
        $sale->save();

        return $sale;
    }

    public function nextNumber(string $serie = self::DEFAULT_SERIE, int $padding = 6): string
    {
        $sequence = SaleSequence::query()
            ->where('serie', $serie)
            ->lockForUpdate()
            ->first();

        if ($sequence === null) {
            try {
                SaleSequence::query()->create([
                    'serie' => $serie,
                    'current_number' => 0,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Another transaction inserted the serie row first.
            }

            $sequence = SaleSequence::query()
                ->where('serie', $serie)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $sequence->increment('current_number');

        return $sequence->serie.'-'.str_pad((string) $sequence->current_number, $padding, '0', STR_PAD_LEFT);
    }

    private function backfillAccount(Account $account): bool
    {
        if (! $account->table_session_id) {
            return false;
        }

        $totals = $this->billing->totalsFor($account);
        $paid = Money::round((float) $account->payments->sum(fn (Payment $payment) => (float) $payment->amount));
        if ($totals['total'] <= 0 && $paid <= 0) {
            return false;
        }
        if ($totals['total'] <= 0) {
            $totals['total'] = $paid;
            $totals['subtotal'] = $paid;
            $totals['tax_amount'] = 0.0;
        }

        $userId = $account->payments->first()?->user_id
            ?? $account->session?->waiter_id
            ?? $account->session?->opened_by
            ?? User::query()->orderBy('id')->value('id');
        if (! $userId) {
            return false;
        }

        $payments = $account->payments->sortBy('created_at')->values();
        $firstAt = $payments->first()?->created_at ?? $account->opened_at ?? $account->created_at;
        $lastAt = $account->closed_at ?? $payments->last()?->created_at ?? $firstAt ?? now();
        $openedAt = $firstAt ?? $lastAt;
        $paidInFull = $account->status === AccountStatus::Paid;

        $sale = Sale::query()->create([
            'account_id' => $account->id,
            'table_session_id' => $account->table_session_id,
            'user_id' => $userId,
            'sale_number' => $this->nextNumber(),
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'discount_amount' => 0,
            'total' => $totals['total'],
            'status' => $paidInFull ? SaleStatus::Closed : SaleStatus::Open,
            'notes' => self::BACKFILL_NOTE,
            'closed_at' => $paidInFull ? $lastAt : null,
        ]);

        $sale->forceFill([
            'created_at' => $openedAt,
            'updated_at' => $lastAt,
        ])->save();

        $this->syncItems($sale, $account);
        Payment::query()
            ->where('account_id', $account->id)
            ->whereNull('sale_id')
            ->update(['sale_id' => $sale->id]);

        return true;
    }

    private function syncItems(Sale $sale, Account $account): void
    {
        $account->loadMissing('allocations.orderItem');

        foreach ($account->allocations as $allocation) {
            $item = $allocation->orderItem;
            if ($item === null || $item->status === OrderItemStatus::Cancelled) {
                continue;
            }

            SaleItem::query()->create([
                'sale_id' => $sale->id,
                'order_item_id' => $item->id,
                'product_name' => $item->product_name ?: 'Producto',
                'quantity' => max(1, (int) round((float) $allocation->quantity)),
                'unit_price' => $item->unit_price ?? $item->product_price ?? 0,
                'modifiers_total' => $item->modifiers_total ?? 0,
                'subtotal' => $allocation->amount,
                'tax_amount' => $item->tax_amount ?? 0,
                'discount_amount' => 0,
                'total' => $allocation->amount,
            ]);
        }
    }
}
