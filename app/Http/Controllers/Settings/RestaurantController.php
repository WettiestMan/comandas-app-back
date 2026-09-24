<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateRestaurantRequest;
use App\Services\Settings\RestaurantSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class RestaurantController extends Controller
{
    public function __construct(private RestaurantSettingsService $settings) {}

    public function show(): JsonResponse
    {
        return ApiResponse::success($this->settings->restaurant());
    }

    public function update(UpdateRestaurantRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->updateRestaurant($request->validated()));
    }
}
