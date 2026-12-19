<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response|JsonResponse|RedirectResponse
    {
        $user = $request->user('web');
        if (! $user) {
            return $next($request);
        }

        if ($user->status === 'suspended' && ! $user->isRestricted()) {
            $user->forceFill(['status' => 'active'])->save();
        }

        if (! $user->isRestricted()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['status' => 'error', 'message' => 'This account is currently restricted.'], 403);
        }

        return redirect()->route('login')->withErrors(['email' => 'This account is currently restricted. Contact support for assistance.']);
    }
}
