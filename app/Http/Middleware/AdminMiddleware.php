<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $user = $request->user('admin');

        if (! $user) {
            return redirect()->route('admin.login');
        }

        if (! $user->is_admin || in_array($user->status, ['suspended', 'inactive', 'banned'], true) || ($permission && ! $user->hasAdminPermission($permission))) {
            abort(403);
        }

        return $next($request);
    }
}
