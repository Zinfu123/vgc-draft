<?php

namespace App\Http\Middleware;

use App\Support\DevTools\DevTools;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dev tool actions need either a site admin or a browser session that was
 * unlocked with DEV_TOOLS_TOKEN. Signing in as a test user keeps the unlock,
 * so the operator can hop between coaches.
 */
class EnsureDevToolsUnlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->can('site-admin')) {
            $request->session()->put(DevTools::SESSION_UNLOCKED, true);
        }

        if (! $request->session()->get(DevTools::SESSION_UNLOCKED, false)) {
            return redirect()->route('dev-tools.index')->withErrors(['token' => 'Unlock dev tools first.']);
        }

        return $next($request);
    }
}
