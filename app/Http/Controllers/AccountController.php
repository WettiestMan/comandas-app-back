<?php

namespace App\Http\Controllers;

use App\Http\Requests\Accounts\MoveAccountItemRequest;
use App\Http\Requests\Accounts\RegisterPaymentsRequest;
use App\Http\Requests\Accounts\SplitAccountRequest;
use App\Http\Requests\Accounts\StoreAccountRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\PaymentResource;
use App\Models\Account;
use App\Services\AccountService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AccountController extends Controller
{
    public function __construct(private AccountService $accounts) {}

    public function store(StoreAccountRequest $request): JsonResponse
    {
        $account = $this->accounts->create($request->validated());

        return ApiResponse::success(
            (new AccountResource($account))->resolve(),
            'Cuenta creada',
            201,
        );
    }

    public function split(SplitAccountRequest $request, Account $account): JsonResponse
    {
        $accounts = $this->accounts->split($account, $request->validated());

        return ApiResponse::success(
            AccountResource::collection($accounts)->resolve(),
            'Cuenta dividida',
        );
    }

    public function discard(Account $account): JsonResponse
    {
        $destination = $this->accounts->discard($account);

        return ApiResponse::success(
            (new AccountResource($destination))->resolve(),
            'Cuenta descartada y productos recuperados',
        );
    }

    public function moveItem(MoveAccountItemRequest $request, Account $account): JsonResponse
    {
        $this->accounts->moveItem($account, $request->validated('order_item_id'));

        return ApiResponse::success(null, 'Producto movido');
    }

    public function preBill(Account $account): JsonResponse
    {
        return ApiResponse::success($this->accounts->preBill($account));
    }

    public function payments(RegisterPaymentsRequest $request, Account $account): JsonResponse
    {
        $payments = $this->accounts->registerPayments($account, $request->validated());

        return ApiResponse::success(
            PaymentResource::collection($payments)->resolve(),
            'Pago registrado',
        );
    }

    public function receipt(Account $account): JsonResponse
    {
        $sale = $account->sale()
            ->with(['items', 'payments.paymentMethod', 'cashier', 'session.table'])
            ->first();

        if ($sale === null) {
            return ApiResponse::error('La cuenta todavía no tiene un comprobante emitido.', 404);
        }

        return ApiResponse::success([
            'id' => (string) $sale->id,
            'number' => $sale->sale_number,
            'type' => $sale->receipt_type,
            'issued_at' => $sale->issued_at?->toIso8601String(),
            'cashier' => $sale->cashier?->name,
            'table_code' => $sale->session?->table?->displayCode(),
            'subtotal' => (float) $sale->subtotal,
            'tax_amount' => (float) $sale->tax_amount,
            'total' => (float) $sale->total,
            'items' => $sale->items->map(fn ($item) => [
                'name' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'total' => (float) $item->total,
            ])->values(),
            'payments' => $sale->payments->map(fn ($payment) => [
                'method' => $payment->paymentMethod?->name ?? $payment->method,
                'amount' => (float) $payment->amount,
                'received_amount' => (float) ($payment->received_amount ?? $payment->amount),
                'change_amount' => (float) ($payment->change_amount ?? 0),
                'reference' => $payment->reference,
            ])->values(),
        ]);
    }
}
