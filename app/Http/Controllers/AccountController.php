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
}
