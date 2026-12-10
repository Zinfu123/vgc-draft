<?php

namespace App\Http\Middleware;

use App\Support\DevTools\DevTools;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Second lock behind the conditional route registration: even if the dev
 * routes were somehow registered (e.g. a stale route cache), they 404 unless
 * dev tools are enabled for a non-production environment right now.
 */
class EnsureDevToolsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(DevTools::enabled(), 404);

        return $next($request);
    }
}
