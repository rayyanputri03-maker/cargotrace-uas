<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class EnsureCargoRole
{
    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        $user = $request->user() ?? auth()->user();

        if (!$user && $request->hasHeader('X-User-Id')) {
            $user = User::find((int) $request->header('X-User-Id'));
        }

        $role = 'operator';
        if ($user && Schema::hasColumn('users', 'role') && !empty($user->role)) {
            $role = strtolower((string) $user->role);
        } elseif ($request->hasHeader('X-User-Role')) {
            $role = strtolower((string) $request->header('X-User-Role'));
        }

        if ($role === 'logistics_operator' || $role === 'logistics operator') {
            $role = 'operator';
        } elseif ($role === 'administrator') {
            $role = 'admin';
        }

        $normalizedAllowed = array_map(fn ($r) => strtolower($r), $allowedRoles);

        if (!empty($normalizedAllowed) && !in_array($role, $normalizedAllowed, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden. Your role does not have permission for this resource.',
                'current_role' => $role,
            ], 403);
        }

        $request->attributes->set('cargo_role', $role);
        $request->attributes->set('cargo_user_id', $user?->id ?? User::value('id') ?? 1);

        return $next($request);
    }
}