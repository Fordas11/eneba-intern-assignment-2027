<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware runs before the controller. This one lets only seller accounts through: a signed-in buyer
 * gets 403 (they are known, just not allowed). Runs after auth:sanctum, so there is always a user.
 */
class EnsureSeller
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()->isSeller() && $request->user()->seller !== null, 403, 'Only seller accounts can use the seller dashboard.');

        return $next($request);
    }
}
