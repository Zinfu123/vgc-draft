<?php

namespace App\Http\Middleware;

use App\Support\RequestQueryStats;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds a Server-Timing header (total app time, DB time and query count) so slow pages
 * can be spotted in the browser's network tab. Only shown outside production or to site admins.
 */
class AddServerTimingHeader
{
    public function __construct(private RequestQueryStats $queryStats) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);

        $response = $next($request);

        if (! $this->shouldExpose($request)) {
            return $response;
        }

        $appMilliseconds = (microtime(true) - $startedAt) * 1000;

        $response->headers->set('Server-Timing', sprintf(
            'app;dur=%.1f, db;dur=%.1f;desc="%d queries"',
            $appMilliseconds,
            $this->queryStats->milliseconds,
            $this->queryStats->count,
        ));

        return $response;
    }

    private function shouldExpose(Request $request): bool
    {
        if (! app()->isProduction()) {
            return true;
        }

        return $request->user()?->can('site-admin') ?? false;
    }
}
