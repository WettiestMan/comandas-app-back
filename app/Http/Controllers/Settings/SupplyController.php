<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreSupplyRequest;
use App\Models\Ingredient;
use App\Services\Settings\InventorySettingsService;
use App\Support\ApiResponse;
use App\Support\SettingsInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplyController extends Controller
{
    public function __construct(private InventorySettingsService $settings) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->settings->paginateSupplies([
            'search' => $request->query('search'),
            'page' => SettingsInput::page($request),
            'page_size' => SettingsInput::pageSize($request, 10),
            'sort_by' => SettingsInput::query($request, 'sort_by', 'name'),
            'sort_dir' => SettingsInput::sortDir($request),
            'category' => $request->query('category'),
            'warehouse_id' => SettingsInput::query($request, 'warehouse_id'),
        ]));
    }

    public function store(StoreSupplyRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->createSupply($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreSupplyRequest $request, Ingredient $supply): JsonResponse
    {
        return ApiResponse::success($this->settings->updateSupply($supply, $request->validated()));
    }

    public function destroy(Ingredient $supply): JsonResponse
    {
        $this->settings->deleteSupply($supply);

        return ApiResponse::success(null);
    }
}
