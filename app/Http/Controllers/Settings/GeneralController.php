<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreFloorTableRequest;
use App\Http\Requests\Settings\StoreZoneRequest;
use App\Http\Requests\Settings\UpdateGeneralSettingsRequest;
use App\Http\Requests\Settings\UpdateScheduleRequest;
use App\Models\RestaurantZone;
use App\Models\Table;
use App\Services\Settings\GeneralSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class GeneralController extends Controller
{
    public function __construct(private GeneralSettingsService $settings) {}

    public function checklist(): JsonResponse
    {
        return ApiResponse::success($this->settings->checklist());
    }

    public function show(): JsonResponse
    {
        return ApiResponse::success($this->settings->general());
    }

    public function update(UpdateGeneralSettingsRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->updateGeneral($request->validated()));
    }

    public function zones(): JsonResponse
    {
        return ApiResponse::success($this->settings->zones());
    }

    public function storeZone(StoreZoneRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->createZone($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function updateZone(StoreZoneRequest $request, RestaurantZone $zone): JsonResponse
    {
        return ApiResponse::success($this->settings->updateZone($zone, $request->validated()));
    }

    public function destroyZone(RestaurantZone $zone): JsonResponse
    {
        $this->settings->deleteZone($zone);

        return ApiResponse::success(null);
    }

    public function tables(): JsonResponse
    {
        return ApiResponse::success($this->settings->floorTables());
    }

    public function storeTable(StoreFloorTableRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->createFloorTable($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function updateTable(StoreFloorTableRequest $request, Table $floorTable): JsonResponse
    {
        return ApiResponse::success($this->settings->updateFloorTable($floorTable, $request->validated()));
    }

    public function destroyTable(Table $floorTable): JsonResponse
    {
        $this->settings->deleteFloorTable($floorTable);

        return ApiResponse::success(null);
    }

    public function schedule(): JsonResponse
    {
        return ApiResponse::success($this->settings->schedule());
    }

    public function updateSchedule(UpdateScheduleRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->updateSchedule($request->validated()));
    }
}
