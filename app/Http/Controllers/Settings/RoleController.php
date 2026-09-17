<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreAccessRoleRequest;
use App\Models\Role;
use App\Services\Settings\AccessSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    public function __construct(private AccessSettingsService $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->roles());
    }

    public function store(StoreAccessRoleRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->createRole($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreAccessRoleRequest $request, Role $accessRole): JsonResponse
    {
        return ApiResponse::success($this->settings->updateRole($accessRole, $request->validated()));
    }

    public function destroy(Role $accessRole): JsonResponse
    {
        $this->settings->deleteRole($accessRole);

        return ApiResponse::success(null);
    }
}
