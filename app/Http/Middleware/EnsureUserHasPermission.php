<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasPermission
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        $user?->loadMissing('roles.permissions');

        $allowed = $user !== null && collect($permissions)->contains(
            fn (string $permission): bool => $user->hasPermission($permission)
        );

        if (! $allowed) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para esta operación.',
            ], 403);
        }

        return $next($request);
    }
}
