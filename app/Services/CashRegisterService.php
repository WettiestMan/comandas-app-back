<?php

namespace App\Services;

use App\Exceptions\BusinessConflictException;
use App\Http\Requests\Cash\ClosedCashSessionsRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class CashRegisterService
{
    public function current(User $user): ?CashSession
    {
        return CashSession::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['OPEN', 'CLOSING'])
            ->latest('opened_at')
            ->first();
    }

    public function open(User $user, float $openingAmount): CashSession
    {
        return DB::transaction(function () use ($user, $openingAmount) {
            $existing = CashSession::query()
                ->where('user_id', $user->id)
                ->whereIn('status', ['OPEN', 'CLOSING'])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw new BusinessConflictException('Turno ya iniciado. Ingresa directamente al módulo de ventas.');
            }

            $branch = Branch::query()->where('is_main', true)->first() ?? Branch::query()->first();

            return CashSession::query()->create([
                'user_id' => $user->id,
                'branch_id' => $branch?->id,
                'status' => 'OPEN',
                'opening_amount' => Money::round($openingAmount),
                'opened_at' => now(),
            ]);
        });
    }

    /** @return array<string, mixed> */
    public function closingSummary(User $user): array
    {
        $session = $this->current($user);
        if ($session === null) {
            throw new BusinessConflictException('No existe un turno abierto para cerrar.');
        }
        if ($session->status === 'OPEN') {
            $session->update(['status' => 'CLOSING']);
        }
        $payments = Payment::query()
            ->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.user_id', $user->id)
            ->where('payments.created_at', '>=', $session->opened_at)
            ->selectRaw('payments.method, SUM(payments.amount) as total')
            ->groupBy('payments.method')
            ->pluck('total', 'method')
            ->map(fn ($amount) => Money::round((float) $amount))
            ->all();

        $salesTotal = Money::round(array_sum($payments));
        $expectedAmount = Money::add((float) $session->opening_amount, $salesTotal);

        return [
            'session' => $this->serialize($session),
            'payment_summary' => $payments,
            'sales_total' => $salesTotal,
            'expected_amount' => $expectedAmount,
        ];
    }

    /** @param array<string, mixed> $countedBreakdown */
    public function close(User $user, array $countedBreakdown): CashSession
    {
        return DB::transaction(function () use ($user, $countedBreakdown) {
            $summary = $this->closingSummary($user);
            $session = CashSession::query()->whereKey($summary['session']['id'])->lockForUpdate()->firstOrFail();
            $normalized = collect($countedBreakdown)
                ->mapWithKeys(fn ($amount, $method) => [(string) $method => Money::round((float) $amount)])
                ->all();
            $countedAmount = Money::round(array_sum($normalized));
            $expectedAmount = (float) $summary['expected_amount'];

            $session->update([
                'status' => 'CLOSED',
                'expected_amount' => $expectedAmount,
                'counted_amount' => $countedAmount,
                'discrepancy' => Money::subtract($countedAmount, $expectedAmount),
                'payment_summary' => $summary['payment_summary'],
                'counted_breakdown' => $normalized,
                'closed_at' => now(),
            ]);

            return $session->fresh();
        });
    }

    /** @return array<string, mixed> */
    public function closedSessions(ClosedCashSessionsRequest $meta): array
    {
        $query = CashSession::query()
            ->with('user:id,name')
            ->where('status', 'CLOSED')
            ->latest('opened_at');

        if ($meta['from'] !== null) {
            $query->whereDate('closed_at', '>=', $meta['from']);
        }

        if ($meta['to'] !== null) {
            $query->whereDate('closed_at', '<=', $meta['to']);
        }

        if ($meta['cashier_id'] !== null) {
            $query->where('user_id', $meta['cashier_id']);
        }

        if ($meta->boolean('differences_only')) {
            $query->where('discrepancy', '!=', 0);
        }

        $query->orderByDesc('closed_at');

        $perPage = (int) ($meta['per_page'] ?? 10);
        $page = (int) ($meta['page'] ?? 1);

        $total = (clone $query)->count();
        $sessions = $query->forPage($page, $perPage)->get();

        return [
            'data' => $sessions->map(fn (CashSession $session) => [
                ...$this->serialize($session),
                'username' => $session->user?->name,
            ])->all(),
            'meta' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => (int) ceil($total / max($perPage, 1)),
            ],
        ];
    }

    public function findById(int $sessionId): ?array
    {
        $session = CashSession::query()
            ->with([
                'user:id,name',
                'sales.payments.paymentMethod',
                'sales.payments.operation',
            ])
            ->find($sessionId);

        if ($session === null) {
            return null;
        }

        return [
            ...$this->serialize($session),
            'username' => $session->user?->name,
            'sales' => $session->sales,
        ];
    }

    public function requireOpen(User $user): CashSession
    {
        $session = $this->current($user);
        if ($session === null || $session->status !== 'OPEN') {
            throw new BusinessConflictException('Debe abrir caja para poder registrar ventas.');
        }

        return $session;
    }

    /** @return array<string, mixed> */
    public function serialize(CashSession $session): array
    {
        return [
            'id' => (string) $session->id,
            'status' => $session->status,
            'opening_amount' => (float) $session->opening_amount,
            'expected_amount' => $session->expected_amount === null ? null : (float) $session->expected_amount,
            'counted_amount' => $session->counted_amount === null ? null : (float) $session->counted_amount,
            'discrepancy' => $session->discrepancy === null ? null : (float) $session->discrepancy,
            'payment_summary' => $session->payment_summary ?? [],
            'counted_breakdown' => $session->counted_breakdown ?? [],
            'opened_at' => $session->opened_at?->toIso8601String(),
            'closed_at' => $session->closed_at?->toIso8601String(),
        ];
    }
}
