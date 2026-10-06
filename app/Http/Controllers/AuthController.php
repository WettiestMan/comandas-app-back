<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Restaurant;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\RefreshTokenService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Cookie;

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

    public function login(Request $request, RefreshTokenService $refreshTokens): JsonResponse
    {
        $origin = $request->headers->get('Origin');
        if ($origin !== null && ! $this->isTrustedOrigin($origin)) {
            return response()->json([
                'success' => false,
                'message' => 'Origen no permitido',
                'data' => null,
            ], 403);
        }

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

        $guard = Auth::guard('api');
        $token = $guard->attempt($request->only('email', 'password'));
        if (! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Credenciales inválidas',
                'data' => null,
            ], 401);
        }

        /** @var User|null $user */
        $user = $guard->user();
        if (! $user instanceof User || ! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Credenciales inválidas',
                'data' => null,
            ], 401);
        }

        $user->increment('token_version');
        $token = JWTAuth::fromUser($user);
        $refreshToken = $refreshTokens->issue($user, $request->boolean('remember'));

        $response = response()->json([
            'success' => true,
            'message' => 'Autenticación correcta',
            'data' => $this->buildAuthPayload($user, $token),
        ]);

        return $this->withRefreshCookie($response, $refreshToken['token'], $refreshToken['remember'], $refreshToken['expires_at']);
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

    public function logout(Request $request, RefreshTokenService $refreshTokens): JsonResponse
    {
        Auth::logout();
        $refreshTokens->revoke($request->cookie((string) config('auth.refresh.cookie')));

        $response = response()->json([
            'success' => true,
            'message' => 'bye!',
        ]);

        return $this->withRefreshCookie($response, null);
    }

    public function refresh(Request $request, RefreshTokenService $refreshTokens): JsonResponse
    {
        if (! $this->isTrustedOrigin($request->headers->get('Origin'))) {
            return response()->json([
                'success' => false,
                'message' => 'Origen no permitido',
                'data' => null,
            ], 403);
        }

        $rotated = $refreshTokens->rotate($request->cookie((string) config('auth.refresh.cookie')));

        if ($rotated === null) {
            $response = response()->json([
                'success' => false,
                'message' => 'Token inválido',
                'data' => null,
            ], 401);

            return $this->withRefreshCookie($response, null);
        }

        $token = JWTAuth::fromUser($rotated['user']);
        $response = response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $this->buildAuthPayload($rotated['user'], $token),
        ]);

        return $this->withRefreshCookie($response, $rotated['token'], $rotated['remember'], $rotated['expires_at']);
    }

    private function isTrustedOrigin(?string $origin): bool
    {
        $requestOrigin = is_string($origin) ? parse_url($origin) : false;
        $frontendOrigin = parse_url((string) 'https://comandas-app-front-production.up.railway.app');

        if (
            ! is_array($requestOrigin)
            || ! is_array($frontendOrigin)
            || ! isset($requestOrigin['scheme'], $requestOrigin['host'], $frontendOrigin['scheme'], $frontendOrigin['host'])
        ) {
            return false;
        }

        $normalize = static function (array $parts): string {
            $scheme = strtolower($parts['scheme']);
            $host = strtolower($parts['host']);
            $port = $parts['port'] ?? match ($scheme) {
                'http' => 80,
                'https' => 443,
                default => null,
            };

            return $scheme.'://'.$host.($port === null ? '' : ':'.$port);
        };

        return hash_equals($normalize($frontendOrigin), $normalize($requestOrigin));
    }

    private function withRefreshCookie(
        JsonResponse $response,
        ?string $value,
        bool $remember = false,
        ?\DateTimeInterface $expiresAt = null,
    ): JsonResponse {
        $expires = $value === null ? now()->subYear() : ($remember ? $expiresAt : 0);
        $cookie = Cookie::create(
            (string) config('auth.refresh.cookie'),
            $value,
            $expires,
            (string) config('auth.refresh.cookie_path'),
            null,
            (bool) config('auth.refresh.cookie_secure'),
            true,
            false,
            (string) config('auth.refresh.cookie_same_site'),
        );

        return $response->withCookie($cookie);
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
                        'message' => 'Mensaje enviado, revise su correo',
                    ], 200);
                default:
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Ocurrió un error, inténtelo más tarde',
                    ], 400);
            }
        } catch (\Exception $ex) {
            return response()->json([
                'status' => 'error',
                'message' => config('app.env') === 'local'
                    ? $ex->getMessage()
                    : 'Ocurrió un error, inténtelo más tarde',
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
                'message' => 'Datos inválidos.',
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
                'message' => 'Error restableciendo contraseña, intente de nuevo',
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Su contraseña ha sido modificada.',
            'data' => null,
        ]);
    }
}
