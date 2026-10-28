<?php

namespace App\Http\Controllers;

use App\Http\Requests\Cash\CloseCashSessionRequest;
use App\Http\Requests\Cash\ClosedCashSessionsRequest;
use App\Http\Requests\Cash\OpenCashSessionRequest;
use App\Models\User;
use App\Services\CashRegisterService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CashRegisterController extends Controller
{
    public function __construct(private CashRegisterService $cashRegister) {}

    public function current(): JsonResponse
    {
        /** @var User $user */
        $user = auth('api')->user();
        $session = $this->cashRegister->current($user);

        return ApiResponse::success($session ? $this->cashRegister->serialize($session) : null);
    }

    public function index(ClosedCashSessionsRequest $request): JsonResponse
    {
        return ApiResponse::success($this->cashRegister->closedSessions($request));
    }

    public function show(int $sessionId): JsonResponse
    {
        $session = $this->cashRegister->findById($sessionId);
        if ($session === null) {
            return ApiResponse::error('Turno no encontrado.', 404);
        }

        return ApiResponse::success($session);
    }

    public function open(OpenCashSessionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = auth('api')->user();
        $session = $this->cashRegister->open($user, (float) $request->validated('opening_amount'));

        return ApiResponse::success($this->cashRegister->serialize($session), 'Turno iniciado', 201);
    }

    public function closingSummary(): JsonResponse
    {
        /** @var User $user */
        $user = auth('api')->user();

        return ApiResponse::success($this->cashRegister->closingSummary($user));
    }

    public function close(CloseCashSessionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = auth('api')->user();
        $session = $this->cashRegister->close($user, $request->validated('counted_breakdown'));

        return ApiResponse::success($this->cashRegister->serialize($session), 'Turno cerrado');
    }
}
