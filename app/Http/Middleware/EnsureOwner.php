<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOwner
{
    /**
     * Allow only active Owner accounts.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasActiveRole(UserRole::Owner)) {
            abort(403);
        }

        return $next($request);
    }
}
