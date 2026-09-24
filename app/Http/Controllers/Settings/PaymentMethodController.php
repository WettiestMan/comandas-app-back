<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StorePaymentMethodRequest;
use App\Http\Requests\Settings\UpdateTaxRequest;
use App\Models\PaymentMethod;
use App\Services\Settings\PaymentSettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class PaymentMethodController extends Controller
{
    public function __construct(private PaymentSettingsService $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->methods());
    }

    public function store(StorePaymentMethodRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->createMethod($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StorePaymentMethodRequest $request, PaymentMethod $paymentMethod): JsonResponse
    {
        return ApiResponse::success($this->settings->updateMethod($paymentMethod, $request->validated()));
    }

    public function destroy(PaymentMethod $paymentMethod): JsonResponse
    {
        $this->settings->deleteMethod($paymentMethod);

        return ApiResponse::success(null);
    }

    public function taxes(): JsonResponse
    {
        return ApiResponse::success($this->settings->taxes());
    }

    public function updateTaxes(UpdateTaxRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->updateTaxes($request->validated()));
    }
}
