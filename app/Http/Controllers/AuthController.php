<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validate = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
            'remember' => 'sometimes|boolean',
        ]);

        if ($validate->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'The given data was invalid.',
                'errors' => $validate->errors()->toArray(),
            ], 400);
        }

        $credentials = $request->only('email', 'password');

        /**
         * @var User|null $user
         */
        $user = Auth::getProvider()->retrieveByCredentials($credentials);
        if (! $user?->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'unauthorized',
            ], 401);
        }
        $user->token_version++;
        $user->save();

        // $token = auth()->guard('api')->attempt();
        $token = Auth::attempt($credentials, (bool) $request->input('remember'));
        if (! $token) {
            return response()->json([
                'success' => false,
                'message' => 'unauthorized',
            ], 401);
        }

        $responseUser = $user->toArray();

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $responseUser,
                'permissions' => $this->getDevelopmentPermissions(),
                'roles' => $this->getDevelopmentRoles(),
                'token' => $token,
                'token_type' => 'bearer',
                'expires_in' => config('jwt.ttl') * 60,
            ],
        ]);
    }

    public function me(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user,
                'permissions' => $this->getDevelopmentPermissions(),
                'roles' => $this->getDevelopmentRoles(),
            ],
        ]);
    }

    private function getDevelopmentPermissions(): array
    {
        if (! App::environment('local')) {
            return [];
        }

        return [
            'dashboard.view',
            'tables.view',
            'tables.manage',
            'orders.view',
            'orders.create',
            'orders.update',
            'orders.cancel',
            'kitchen.view',
            'kitchen.update_status',
            'inventory.view',
            'inventory.manage',
            'inventory.adjust',
            'products.view',
            'products.manage',
            'recipes.view',
            'recipes.manage',
            'cash.view',
            'cash.open',
            'cash.close',
            'sales.view',
            'sales.create',
            'reports.view',
            'users.view',
            'users.manage',
            'settings.view',
            'settings.manage',
        ];
    }

    private function getDevelopmentRoles(): array
    {
        if (! App::environment('local')) {
            return [];
        }

        return [
            [
                'id' => 1,
                'code' => 'ADMIN',
                'name' => 'Administrador',
            ],
        ];
    }

    public function logout(): JsonResponse
    {
        Auth::logout();

        return response()->json([
            'success' => true,
            'message' => 'bye!',
            'data' => null,
        ]);
    }

    public function refresh(): JsonResponse
    {
        /** @var JWTGuard $guard */
        $guard = Auth::guard('api');

        return response()->json([
            'success' => true,
            'data' => [
                'user' => Auth::user(),
                'authorization' => [
                    'token' => $guard->refresh(),
                    'type' => 'bearer',
                ],
            ],
        ]);
    }

    public function forgot(Request $request): JsonResponse
    {
        $validate = Validator::make($request->all(), [
            'email' => 'required|string|email',
        ]);

        if ($validate->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'The given data was invalid.',
                'errors' => $validate->errors()->toArray(),
            ], 400);
        }

        try {
            $status = Password::sendResetLink(
                $request->only('email'),

            );

            switch ($status) {
                case Password::ResetLinkSent:
                    return response()->json([
                        'success' => true,
                        'message' => trans($status),
                        'data' => null,
                    ], 200);
                default:
                    return response()->json([
                        'success' => false,
                        'message' => trans($status),
                    ], 400);
            }
        } catch (\Exception $ex) {
            return response()->json([
                'success' => false,
                'message' => config('app.env') === 'local' ? $ex->getMessage() : 'unknown error',
            ], 500);
        }
    }

    public function showResetForm(Request $request, string $token): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'token' => $token,
                'email' => $request->query('email'),
            ],
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validate = Validator::make($request->all(), [
            'token' => 'required|string',
            'email' => 'required|string|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validate->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'The given data was invalid.',
                'errors' => $validate->errors()->toArray(),
            ], 400);
        }

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'token_version' => $user->token_version + 1,
                ])->save();
            },
        );

        if ($status !== Password::PasswordReset) {
            return response()->json([
                'success' => false,
                'message' => trans($status),
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => trans($status),
            'data' => null,
        ]);
    }

    /*public function recover(Request $request): JsonResponse
    {
        $validate = Validator::make($request->all(), [
            'old_password' => 'string|required',
            'new_password' => 'string|required|min:8',
            'confirm_password' => 'string|required|same:new_password',
        ]);

        if ($validate->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validate->errors(),
            ]);
        }

        try {
            if (!Hash::check(request('old_password'), Auth::user()->password)) {
                return request()->json([
                    'status' => 'error',
                    'message' =>
                ])
            }
        }
    }*/
}
