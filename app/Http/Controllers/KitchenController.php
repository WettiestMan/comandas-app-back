<?php

namespace App\Http\Controllers;

use App\Http\Requests\Kitchen\KitchenReasonRequest;
use App\Http\Requests\Kitchen\ReleaseGroupRequest;
use App\Http\Requests\Kitchen\ServeGroupRequest;
use App\Models\OrderItem;
use App\Services\KitchenService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KitchenController extends Controller
{
    public function __construct(private KitchenService $kitchen) {}

    public function board(Request $request): JsonResponse
    {
        return ApiResponse::success($this->kitchen->board($request->query('area_id')));
    }

    public function coordination(Request $request): JsonResponse
    {
        return ApiResponse::success($this->kitchen->coordination($request->query('course')));
    }

    public function dispatch(): JsonResponse
    {
        return ApiResponse::success($this->kitchen->dispatch());
    }

    public function start(OrderItem $orderItem): JsonResponse
    {
        return ApiResponse::success($this->kitchen->start($orderItem), 'Preparación iniciada');
    }

    public function ready(OrderItem $orderItem): JsonResponse
    {
        return ApiResponse::success($this->kitchen->ready($orderItem), 'Plato marcado listo');
    }

    public function release(OrderItem $orderItem): JsonResponse
    {
        return ApiResponse::success($this->kitchen->release($orderItem), 'Plato liberado');
    }

    public function releaseGroup(ReleaseGroupRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $this->kitchen->releaseGroup($data['table_session_id'], $data['account_id'], $data['service_course']),
        );
    }

    public function serve(OrderItem $orderItem): JsonResponse
    {
        return ApiResponse::success($this->kitchen->serve($orderItem), 'Plato servido');
    }

    public function serveGroup(ServeGroupRequest $request): JsonResponse
    {
        return ApiResponse::success($this->kitchen->serveGroup($request->validated('ids')));
    }

    public function cancel(KitchenReasonRequest $request, OrderItem $orderItem): JsonResponse
    {
        return ApiResponse::success($this->kitchen->cancel($orderItem, $request->validated()), 'Producto cancelado');
    }

    public function reject(KitchenReasonRequest $request, OrderItem $orderItem): JsonResponse
    {
        return ApiResponse::success($this->kitchen->reject($orderItem, $request->validated()), 'Producto rechazado');
    }

    public function history(OrderItem $orderItem): JsonResponse
    {
        return ApiResponse::success($this->kitchen->history($orderItem));
    }
}
