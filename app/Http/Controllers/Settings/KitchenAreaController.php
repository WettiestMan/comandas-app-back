<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreKitchenAreaRequest;
use App\Models\PreparationArea;
use App\Services\Settings\KitchenAreaSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class KitchenAreaController extends Controller
{
    public function __construct(private KitchenAreaSettingsService $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->list());
    }

    public function store(StoreKitchenAreaRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->create($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreKitchenAreaRequest $request, PreparationArea $kitchenArea): JsonResponse
    {
        return ApiResponse::success($this->settings->update($kitchenArea, $request->validated()));
    }

    public function destroy(PreparationArea $kitchenArea): JsonResponse
    {
        $this->settings->delete($kitchenArea);

        return ApiResponse::success(null);
    }
}
