<?php

namespace App\Http\Middleware;

use App\Models\Household;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHouseholdMember
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $household = $request->route('household');
        abort_unless($household instanceof Household, 404);

        $membership = $request->user()->households()->whereKey($household->getKey())->first();
        abort_unless($membership, 404);
        $request->attributes->set('householdRole', $membership->pivot->role);

        return $next($request);
    }
}
