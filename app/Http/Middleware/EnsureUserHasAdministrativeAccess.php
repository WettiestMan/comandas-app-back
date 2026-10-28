<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasAdministrativeAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasAdministrativeAccess()) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para esta operación.',
            ], 403);
        }

        return $next($request);
    }
}
