<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreReasonRequest;
use App\Services\Settings\ReasonSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReasonController extends Controller
{
    public function __construct(private ReasonSettingsService $settings) {}

    public function index(Request $request): JsonResponse
    {
        $kind = $request->query('kind');
        $kind = is_string($kind) && $kind !== '' ? $kind : null;

        return ApiResponse::success($this->settings->list($kind));
    }

    public function store(StoreReasonRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->create($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreReasonRequest $request, string $reason): JsonResponse
    {
        return ApiResponse::success($this->settings->update($reason, $request->validated()));
    }

    public function destroy(string $reason): JsonResponse
    {
        $this->settings->delete($reason);

        return ApiResponse::success(null);
    }
}
