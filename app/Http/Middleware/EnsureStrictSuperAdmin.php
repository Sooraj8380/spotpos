<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStrictSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isStrictSuperAdmin()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Only Super Administrators can access analytics.'], 403);
            }

            abort(403, 'Only Super Administrators can access analytics.');
        }

        return $next($request);
    }
}
