<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Super admin tools (Nami console). Hidden (404) for everyone else, and when switched off. */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('nami.console.enabled') && $request->user()?->is_super_admin, 404);

        return $next($request);
    }
}
