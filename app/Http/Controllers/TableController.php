<?php

namespace App\Http\Controllers;

use App\Http\Requests\Tables\OpenTableRequest;
use App\Http\Requests\Tables\UpdateServiceModeRequest;
use App\Http\Resources\TableResource;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Services\TableService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TableController extends Controller
{
    public function __construct(private TableService $tables) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success(
            TableResource::collection($this->tables->list())->resolve(),
            'Mesas obtenidas',
        );
    }

    public function waiters(): JsonResponse
    {
        return ApiResponse::success(
            $this->tables->waiters()->map(fn ($waiter) => [
                'id' => (string) $waiter->id,
                'name' => $waiter->name,
            ])->values(),
        );
    }

    public function show(Table $table): JsonResponse
    {
        $table->load(['activeSession.waiter', 'activeSession.openedByUser', 'activeSession.accounts.allocations.orderItem', 'activeSession.accounts.payments']);

        return ApiResponse::success((new TableResource($table))->resolve());
    }

    public function service(Table $table): JsonResponse
    {
        return ApiResponse::success($this->tables->serviceSnapshot($table));
    }

    public function open(OpenTableRequest $request, Table $table): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            $this->tables->open($table, $user, $request->validated()),
            'Mesa abierta',
            201,
        );
    }

    public function close(Request $request, Table $table): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            $this->tables->close($table, $user),
            'Mesa liberada',
        );
    }

    public function updateServiceMode(UpdateServiceModeRequest $request, Table $table): JsonResponse
    {
        return ApiResponse::success(
            $this->tables->updateServiceMode($table, $request->validated('service_mode')),
            'Modalidad de servicio actualizada',
        );
    }

    public function updateSessionServiceMode(UpdateServiceModeRequest $request, TableSession $tableSession): JsonResponse
    {
        return ApiResponse::success(
            $this->tables->updateSessionServiceMode($tableSession, $request->validated('service_mode')),
            'Modalidad de servicio actualizada',
        );
    }
}
