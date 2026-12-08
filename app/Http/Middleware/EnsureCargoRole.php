<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCargoRole
{
    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        $user = $request->user() ?? auth()->user();

        if (!$user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            return redirect()->guest(route('login'));
        }

        $role = $user->normalizedRole();
        $normalizedAllowed = array_map(fn ($r) => strtolower($r), $allowedRoles);

        if (!empty($normalizedAllowed) && !in_array($role, $normalizedAllowed, true)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden. Your role does not have permission for this resource.',
                    'current_role' => $role,
                ], 403);
            }

            abort(403, 'Forbidden. Your role does not have permission for this resource.');
        }

        $request->attributes->set('cargo_role', $role);
        $request->attributes->set('cargo_user_id', $user->id);

        return $next($request);
    }
}
