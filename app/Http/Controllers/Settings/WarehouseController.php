<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreWarehouseRequest;
use App\Models\Warehouse;
use App\Services\Settings\InventorySettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class WarehouseController extends Controller
{
    public function __construct(private InventorySettingsService $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->warehouses());
    }

    public function store(StoreWarehouseRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->createWarehouse($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreWarehouseRequest $request, Warehouse $warehouse): JsonResponse
    {
        return ApiResponse::success($this->settings->updateWarehouse($warehouse, $request->validated()));
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        $this->settings->deleteWarehouse($warehouse);

        return ApiResponse::success(null);
    }
}
