<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreBranchRequest;
use App\Models\Branch;
use App\Services\Settings\RestaurantSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class BranchController extends Controller
{
    public function __construct(private RestaurantSettingsService $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->branches());
    }

    public function store(StoreBranchRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->createBranch($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreBranchRequest $request, Branch $branch): JsonResponse
    {
        return ApiResponse::success($this->settings->updateBranch($branch, $request->validated()));
    }

    public function destroy(Branch $branch): JsonResponse
    {
        $this->settings->deleteBranch($branch);

        return ApiResponse::success(null);
    }
}
