<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\RegisterAdjustmentRequest;
use App\Http\Requests\Inventory\RegisterReceiptRequest;
use App\Http\Requests\Inventory\RegisterWasteRequest;
use App\Http\Requests\Inventory\ReverseMovementRequest;
use App\Models\InventoryMovement;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(private InventoryService $inventory) {}

    public function stock(Request $request): JsonResponse
    {
        return ApiResponse::success($this->inventory->stock($request->query()));
    }

    public function kardex(Request $request): JsonResponse
    {
        return ApiResponse::success($this->inventory->kardex($request->query()));
    }

    public function wastes(Request $request): JsonResponse
    {
        return ApiResponse::success($this->inventory->wastes($request->query()));
    }

    public function meta(): JsonResponse
    {
        return ApiResponse::success($this->inventory->meta());
    }

    public function storeWaste(RegisterWasteRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->inventory->registerWaste($request->validated(), $user), 'Merma registrada', 201);
    }

    public function storeReceipt(RegisterReceiptRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->inventory->registerReceipt($request->validated(), $user), 'Ingreso registrado', 201);
    }

    public function storeAdjustment(RegisterAdjustmentRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->inventory->registerAdjustment($request->validated(), $user), 'Ajuste registrado', 201);
    }

    public function reverse(ReverseMovementRequest $request, InventoryMovement $movement): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->inventory->reverse($movement, $request->validated(), $user), 'Reverso registrado');
    }
}
