<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreDishRequest;
use App\Models\Product;
use App\Services\Settings\DishSettingsService;
use App\Support\ApiResponse;
use App\Support\SettingsInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DishController extends Controller
{
    public function __construct(private DishSettingsService $settings) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->settings->paginate([
            'search' => $request->query('search'),
            'page' => SettingsInput::page($request),
            'page_size' => SettingsInput::pageSize($request, 8),
            'sort_by' => SettingsInput::query($request, 'sort_by', 'name'),
            'sort_dir' => SettingsInput::sortDir($request),
            'category' => $request->query('category'),
            'kitchen_area_id' => SettingsInput::query($request, 'kitchen_area_id'),
        ]));
    }

    public function store(StoreDishRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->create($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreDishRequest $request, Product $dish): JsonResponse
    {
        return ApiResponse::success($this->settings->update($dish, $request->validated()));
    }

    public function duplicate(Product $dish): JsonResponse
    {
        return ApiResponse::success($this->settings->duplicate($dish), 'Operación realizada correctamente', 201);
    }

    public function destroy(Product $dish): JsonResponse
    {
        $this->settings->delete($dish);

        return ApiResponse::success(null);
    }
}
