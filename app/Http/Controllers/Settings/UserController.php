<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreUserRequest;
use App\Models\User;
use App\Services\Settings\AccessSettingsService;
use App\Support\ApiResponse;
use App\Support\SettingsInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(private AccessSettingsService $settings) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->settings->users([
            'search' => SettingsInput::query($request, 'search', ''),
            'page' => SettingsInput::page($request),
            'page_size' => SettingsInput::pageSize($request, 10),
        ]));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        return ApiResponse::success($this->settings->createUser($request->validated()), 'Operación realizada correctamente', 201);
    }

    public function update(StoreUserRequest $request, User $accessUser): JsonResponse
    {
        $actor = $request->user();

        return ApiResponse::success($this->settings->updateUser(
            $accessUser,
            $request->validated(),
            $actor instanceof User ? $actor : null,
        ));
    }

    public function destroy(Request $request, User $accessUser): JsonResponse
    {
        $actor = $request->user();
        $this->settings->deleteUser($accessUser, $actor instanceof User ? $actor : null);

        return ApiResponse::success(null);
    }
}
