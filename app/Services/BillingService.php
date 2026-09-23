<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\OrderItemStatus;
use App\Models\Account;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Tax;
use App\Support\Money;

class BillingService
{
    /**
     * @return array{tax_percent: float, include_tax_in_prices: bool, service_charge_percent: float, tax_rate: float}
     */
    public function taxSettings(): array
    {
        $tax = Tax::query()->where('is_active', true)->orderBy('id')->first();
        $restaurant = Restaurant::query()->where('is_active', true)->orderBy('id')->first();

        $rate = $tax ? (float) $tax->rate : 0.18;
        $serviceCharge = 0.0;
        if ($restaurant?->service_charge_enabled) {
            $serviceCharge = (float) $restaurant->service_charge_percentage;
        }

        return [
            'tax_percent' => Money::round($rate * 100),
            'include_tax_in_prices' => $tax?->is_included_in_price ?? true,
            'service_charge_percent' => Money::round($serviceCharge),
            'tax_rate' => $rate,
        ];
    }

    /**
     * @return array{
     *     subtotal: float,
     *     tax_amount: float,
     *     service_charge: float,
     *     total: float,
     *     paid_amount: float,
     *     pending_balance: float
     * }
     */
    public function totalsFor(Account $account): array
    {
        $settings = $this->taxSettings();
        $account->loadMissing(['allocations.orderItem']);

        $consumed = 0.0;
        foreach ($account->allocations as $allocation) {
            $item = $allocation->orderItem;
            if ($item === null || $item->status === OrderItemStatus::Cancelled) {
                continue;
            }
            $consumed += (float) $allocation->amount;
        }
        $consumed = Money::round($consumed);

        $serviceCharge = 0.0;
        if ($settings['service_charge_percent'] > 0) {
            $serviceCharge = Money::round($consumed * ($settings['service_charge_percent'] / 100));
        }

        if ($settings['include_tax_in_prices']) {
            $total = Money::round($consumed + $serviceCharge);
            $taxAmount = Money::round($total - ($total / (1 + $settings['tax_rate'])));
            $subtotal = Money::subtract($total, $taxAmount);
        } else {
            $subtotal = $consumed;
            $taxAmount = Money::round($subtotal * $settings['tax_rate']);
            $total = Money::round($subtotal + $taxAmount + $serviceCharge);
        }

        $paidAmount = $account->relationLoaded('payments')
            ? Money::round((float) $account->payments->sum('amount'))
            : Money::round((float) Payment::query()->where('account_id', $account->id)->sum('amount'));
        $pendingBalance = max(0, Money::subtract($total, $paidAmount));

        return [
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'service_charge' => $serviceCharge,
            'total' => $total,
            'paid_amount' => $paidAmount,
            'pending_balance' => $pendingBalance,
        ];
    }

    public function refreshStatus(Account $account): Account
    {
        if ($account->status === AccountStatus::Cancelled) {
            return $account;
        }

        $totals = $this->totalsFor($account);

        if ($totals['total'] > 0 && $totals['pending_balance'] <= 0) {
            $account->status = AccountStatus::Paid;
            $account->closed_at = $account->closed_at ?? now();
        } elseif ($totals['paid_amount'] > 0) {
            $account->status = AccountStatus::PartiallyPaid;
            $account->closed_at = null;
        } else {
            $account->status = AccountStatus::Open;
            $account->closed_at = null;
        }

        $account->save();

        return $account;
    }

    public function sessionPendingBalance(int $sessionId): float
    {
        $accounts = Account::query()
            ->where('table_session_id', $sessionId)
            ->whereNot('status', AccountStatus::Cancelled->value)
            ->with(['allocations.orderItem', 'payments'])
            ->get();

        $pending = 0.0;
        foreach ($accounts as $account) {
            $pending += $this->totalsFor($account)['pending_balance'];
        }

        return Money::round($pending);
    }

    public function sessionConsumedTotal(int $sessionId): float
    {
        $accounts = Account::query()
            ->where('table_session_id', $sessionId)
            ->whereNot('status', AccountStatus::Cancelled->value)
            ->with(['allocations.orderItem', 'payments'])
            ->get();

        $consumed = 0.0;
        foreach ($accounts as $account) {
            $consumed += $this->totalsFor($account)['total'];
        }

        return Money::round($consumed);
    }
}
