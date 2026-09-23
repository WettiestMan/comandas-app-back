<?php

namespace App\Http\Controllers;

use App\Http\Requests\Kitchen\KitchenQuantityRequest;
use App\Http\Requests\Kitchen\KitchenReasonRequest;
use App\Http\Requests\Kitchen\ReleaseGroupRequest;
use App\Http\Requests\Kitchen\ServeGroupRequest;
use App\Http\Requests\Kitchen\ServeOrderRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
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

    public function pass(Request $request): JsonResponse
    {
        return ApiResponse::success($this->kitchen->passBoard((int) $request->query('page', 1)));
    }

    public function events(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->kitchen->events((int) $request->query('after_id', 0), $user));
    }

    public function start(KitchenQuantityRequest $request, OrderItem $orderItem): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->kitchen->start($orderItem, $user, $request->validated()), 'Preparación iniciada');
    }

    public function ready(KitchenQuantityRequest $request, OrderItem $orderItem): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->kitchen->ready($orderItem, $user, $request->validated()), 'Cantidad preparada');
    }

    public function release(KitchenQuantityRequest $request, OrderItem $orderItem): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->kitchen->release($orderItem, $user, $request->validated()), 'Cantidad liberada');
    }

    public function releaseGroup(ReleaseGroupRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->kitchen->releaseGroup($request->validated(), $user), 'Grupo liberado');
    }

    public function serve(KitchenQuantityRequest $request, OrderItem $orderItem): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->kitchen->serve($orderItem, $user, $request->validated()), 'Cantidad entregada');
    }

    public function serveGroup(ServeGroupRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        return ApiResponse::success(
            $this->kitchen->serveGroup($data['ids'] ?? [], $user, $data),
            'Entrega confirmada',
        );
    }

    public function serveOrder(ServeOrderRequest $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            $this->kitchen->serveOrder($order, $user, $request->validated()),
            'Entrega conjunta confirmada',
        );
    }

    public function cancel(KitchenReasonRequest $request, OrderItem $orderItem): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->kitchen->cancel($orderItem, $request->validated(), $user), 'Producto cancelado');
    }

    public function reject(KitchenReasonRequest $request, OrderItem $orderItem): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->kitchen->reject($orderItem, $request->validated(), $user), 'Producto rechazado');
    }

    public function history(OrderItem $orderItem): JsonResponse
    {
        return ApiResponse::success($this->kitchen->history($orderItem));
    }
}
