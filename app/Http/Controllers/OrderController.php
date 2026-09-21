<?php

namespace App\Http\Controllers;

use App\Http\Requests\Orders\CancelOrderItemRequest;
use App\Http\Requests\Orders\SendOrderRequest;
use App\Http\Requests\Orders\StoreDraftOrderRequest;
use App\Http\Requests\Orders\StoreOrderItemRequest;
use App\Http\Requests\Orders\UpdateDraftOrderRequest;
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

    public function updateDraft(UpdateDraftOrderRequest $request, Order $order): JsonResponse
    {
        $updated = $this->orders->updateDraft($order, $request->validated('service_mode'));

        return ApiResponse::success((new OrderResource($updated))->resolve(), 'Borrador actualizado');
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

    public function send(SendOrderRequest $request, Order $order): JsonResponse
    {
        $order = $this->orders->send($order, $request->validated('service_mode') ?? null);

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
        /** @var User $user */
        $user = $request->user();
        $item = $this->orders->serveItem($orderItem, $user, $request->only(['quantity', 'idempotency_key', 'version']));

        return ApiResponse::success((new OrderItemResource($item))->resolve(), 'Cantidad entregada');
    }
}
