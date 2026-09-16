<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Restaurant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;

class AuthController extends Controller
{
    /**
     * Mapa de slug de rol a la ruta por defecto que debe abrir el frontend.
     *
     * @var array<string, string>
     */
    private const DEFAULT_ROUTES_BY_ROLE = [
        'admin' => '/dashboard',
        'supervisor' => '/dashboard',
        'cajero' => '/cash',
        'mesero' => '/tables',
        'almacen' => '/inventory',
        'cocina_caliente' => '/kitchen',
        'cocina_fria' => '/kitchen',
        'barra' => '/kitchen',
    ];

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
                'message' => $validate->errors()->first(),
                'data' => null,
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
                'message' => 'Credenciales inválidas',
                'data' => null,
            ], 401);
        }
        $user->token_version++;
        $user->save();

        $token = Auth::attempt($credentials, (bool) $request->input('remember'));
        if (! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Credenciales inválidas',
                'data' => null,
            ], 401);
        }

        return response()->json([
            'success' => true,
            'message' => 'Autenticación correcta',
            'data' => $this->buildAuthPayload($user, $token),
        ]);
    }

    public function me(): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $this->buildSessionPayload($user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAuthPayload(User $user, string $token): array
    {
        return [
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => (int) config('jwt.ttl') * 60,
            ...$this->buildSessionPayload($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSessionPayload(User $user): array
    {
        $roles = $user->roles()->with('permissions')->get();

        $permissions = $roles
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->unique()
            ->values();

        $branch = Branch::with('restaurant')->where('is_main', true)->first()
            ?? Branch::with('restaurant')->first();
        $restaurant = $branch?->restaurant ?? Restaurant::first();

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'roles' => $roles->map(fn (Role $role) => [
                'id' => $role->id,
                'code' => Str::upper($role->slug),
                'name' => $role->name,
            ])->values(),
            'permissions' => $permissions,
            'restaurant' => $restaurant ? [
                'id' => $restaurant->id,
                'name' => $restaurant->commercial_name,
            ] : null,
            'branch' => $branch ? [
                'id' => $branch->id,
                'name' => $branch->name,
            ] : null,
            'default_route' => $this->resolveDefaultRoute($roles),
        ];
    }

    /**
     * @param  Collection<int, Role>  $roles
     */
    private function resolveDefaultRoute(Collection $roles): string
    {
        foreach ($roles as $role) {
            if (isset(self::DEFAULT_ROUTES_BY_ROLE[$role->slug])) {
                return self::DEFAULT_ROUTES_BY_ROLE[$role->slug];
            }
        }

        return '/dashboard';
    }

    public function logout(): JsonResponse
    {
        Auth::logout();

        return response()->json([
            'success' => true,
            'message' => 'bye!',
        ]);
    }

    public function refresh(): JsonResponse
    {
        /** @var JWTGuard $guard */
        $guard = Auth::guard('api');
        $token = $guard->refresh();
        $user = $guard->setToken($token)->user();

        if (! $user instanceof User) {
            return response()->json([
                'success' => false,
                'message' => 'Token inválido',
                'data' => null,
            ], 401);
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $this->buildAuthPayload($user, $token),
        ]);
    }

    public function forgot(Request $request): JsonResponse
    {
        $validate = Validator::make($request->all(), [
            'email' => 'required|string|email',
        ]);

        if ($validate->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validate->errors(),
            ], 400);
        }

        try {
            $status = Password::sendResetLink(
                $request->only('email'),
            );

            switch ($status) {
                case Password::ResetLinkSent:
                    return response()->json([
                        'status' => 'success',
                        'message' => trans($status),
                    ], 200);
                default:
                    return response()->json([
                        'status' => 'error',
                        'message' => trans($status),
                    ], 400);
            }
        } catch (\Exception $ex) {
            return response()->json([
                'status' => 'error',
                'message' => config('app.env') === 'local' ? $ex->getMessage() : 'unknown error',
            ], 500);
        }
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
