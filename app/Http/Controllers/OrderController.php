<?php

namespace App\Http\Controllers;

use App\Http\Requests\Orders\CancelOrderItemRequest;
use App\Http\Requests\Orders\StoreDraftOrderRequest;
use App\Http\Requests\Orders\StoreOrderItemRequest;
use App\Http\Requests\Orders\UpdateOrderItemRequest;
use App\Http\Resources\OrderItemResource;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function draft(StoreDraftOrderRequest $request): JsonResponse
    {
        $session = $this->orders->findSessionOrFail($request->validated('session_id'));
        /** @var User $user */
        $user = $request->user();
        $order = $this->orders->draft($session, $user);
        $status = $order->wasRecentlyCreated ? 201 : 200;

        return ApiResponse::success((new OrderResource($order))->resolve(), 'Borrador obtenido', $status);
    }

    public function addItem(StoreOrderItemRequest $request, Order $order): JsonResponse
    {
        $item = $this->orders->addItem($order, $request->validated());

        return ApiResponse::success((new OrderItemResource($item))->resolve(), 'Producto agregado', 201);
    }

    public function updateItem(UpdateOrderItemRequest $request, OrderItem $orderItem): JsonResponse
    {
        $item = $this->orders->updateItem($orderItem, $request->validated());

        return ApiResponse::success((new OrderItemResource($item))->resolve());
    }

    public function destroyItem(OrderItem $orderItem): JsonResponse
    {
        $this->orders->deleteDraftItem($orderItem);

        return ApiResponse::success(null, 'Producto eliminado');
    }

    public function send(Order $order): JsonResponse
    {
        $order = $this->orders->send($order);

        return ApiResponse::success((new OrderResource($order))->resolve(), 'Comanda enviada a cocina');
    }

    public function cancelItem(CancelOrderItemRequest $request, OrderItem $orderItem): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $item = $this->orders->cancelItem($orderItem, $user, $request->validated());

        return ApiResponse::success((new OrderItemResource($item))->resolve(), 'Producto cancelado');
    }

    public function serveItem(Request $request, OrderItem $orderItem): JsonResponse
    {
        $item = $this->orders->serveItem($orderItem);

        return ApiResponse::success((new OrderItemResource($item))->resolve());
    }
}
