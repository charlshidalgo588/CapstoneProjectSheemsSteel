<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Catches a user who was already logged in when an admin disabled them.
     *
     * Works for BOTH ways your app can authenticate:
     *  - Bearer tokens (Sanctum): every token is revoked, so the old token
     *    stops working immediately. The previous version called
     *    $request->session(), which throws on token-only API requests
     *    because there is no session store.
     *  - Cookie/session SPA: the session is ended, but only if one exists.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status === 'disabled') {
            // Kill all tokens for this user.
            $user->tokens()->delete();

            // Kill the session too, when this request has one.
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'Your account has been disabled. Contact an administrator.',
            ], 403);
        }

        return $next($request);
    }
}