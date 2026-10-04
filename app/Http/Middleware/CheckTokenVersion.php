<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Exception;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

class CheckTokenVersion
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $payload = JWTAuth::setRequest($request)->parseToken()->getPayload();

            $user = User::query()->find($payload->get('sub'));

            if (! $user instanceof User || (int) $payload->get('token_version') !== (int) $user->token_version) {
                return response()->json([
                    'success' => false,
                    'message' => 'Token inválido',
                    'data' => null,
                ], 401);
            }

            return $next($request);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Token inválido',
                'data' => null,
            ], 401);
        }
    }
}
