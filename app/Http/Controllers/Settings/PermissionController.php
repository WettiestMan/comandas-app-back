<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Settings\AccessSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    public function __construct(private AccessSettingsService $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->permissions());
    }
}
