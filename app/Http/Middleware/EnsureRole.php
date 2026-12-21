<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Usage in routes:  EnsureRole::class . ':Administrator,Cashier'
     * Laravel splits the comma list into separate arguments, which is
     * why $roles is variadic.
     *
     * Role names must match UserController::ROLES exactly:
     *   'Administrator', 'Cashier', 'Inventory Staff'
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Belt and braces: EnsureUserIsActive already blocks disabled users.
        if ($user->status === 'disabled') {
            return response()->json([
                'message' => 'Your account has been disabled. Contact an administrator.',
            ], 403);
        }

        // Strict comparison, so a null or unexpected role never passes.
        if (! in_array($user->role, $roles, true)) {
            return response()->json([
                'message' => 'You do not have permission to do this.',
            ], 403);
        }

        return $next($request);
    }
}