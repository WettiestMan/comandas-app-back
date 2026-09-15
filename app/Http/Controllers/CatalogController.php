<?php

namespace App\Http\Controllers;

use App\Services\CatalogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function __construct(private CatalogService $catalog) {}

    public function products(): JsonResponse
    {
        return ApiResponse::success($this->catalog->operationalCatalog());
    }
}
