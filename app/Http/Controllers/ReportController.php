<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\ReportFilterRequest;
use App\Services\ReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function overview(ReportFilterRequest $request): JsonResponse
    {
        try {
            return ApiResponse::success($this->reports->overview($request->validated()), 'Resumen del negocio');
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }
    }

    public function sales(ReportFilterRequest $request): JsonResponse
    {
        try {
            return ApiResponse::success($this->reports->sales($request->validated()), 'Detalle de ventas');
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }
    }

    public function payments(ReportFilterRequest $request): JsonResponse
    {
        try {
            return ApiResponse::success($this->reports->payments($request->validated()), 'Detalle de cobros');
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }
    }

    public function products(ReportFilterRequest $request): JsonResponse
    {
        try {
            return ApiResponse::success($this->reports->products($request->validated()), 'Productos vendidos');
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }
    }

    public function kitchen(ReportFilterRequest $request): JsonResponse
    {
        try {
            return ApiResponse::success($this->reports->kitchen($request->validated()), 'Preparación y entrega');
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }
    }

    public function wastes(ReportFilterRequest $request): JsonResponse
    {
        try {
            return ApiResponse::success($this->reports->wastes($request->validated()), 'Mermas');
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }
    }

    public function export(ReportFilterRequest $request, string $section): StreamedResponse|JsonResponse
    {
        try {
            return $this->reports->export($section, $request->validated());
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }
    }
}
