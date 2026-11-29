<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! in_array($user->role, $roles, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. You do not have permission to access this resource.',
                'required_roles' => $roles,
                'current_role' => $user->role,
            ], 403);
        }

        // Every role this middleware guards is a staff role, so the token must come from the authenticator-code sign-in.
        if (! $user->hasStaffSession()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Sign in to the moderation dashboard with your Google Authenticator code to do this.',
                'two_factor_required' => true,
            ], 403);
        }

        return $next($request);
    }
}
