<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ReorderOrderStatusesRequest;
use App\Http\Requests\Settings\StoreOrderStatusRequest;
use App\Models\OrderStatus;
use App\Services\Settings\OrderStatusSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class OrderStatusController extends Controller
{
    public function __construct(private OrderStatusSettingsService $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->list());
    }

    public function store(StoreOrderStatusRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->create($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreOrderStatusRequest $request, OrderStatus $orderStatus): JsonResponse
    {
        return ApiResponse::success($this->settings->update($orderStatus, $request->validated()));
    }

    public function destroy(OrderStatus $orderStatus): JsonResponse
    {
        $this->settings->delete($orderStatus);

        return ApiResponse::success(null);
    }

    public function reorder(ReorderOrderStatusesRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->reorder($request->validated('ids')));
    }
}
