<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class FloodProtection
{
    /**
     * Rate limit window in seconds.
     */
    private const WINDOW_SECONDS = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $limit = (int) config('global.flood_limit', 0);

        if ($limit <= 0 || $this->shouldSkip($request)) {
            return $next($request);
        }

        $key = 'flood:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $retryAfter = max(1, RateLimiter::availableIn($key));
            $headers = [
                'Retry-After' => (string) $retryAfter,
                'X-RateLimit-Limit' => (string) $limit,
                'X-RateLimit-Remaining' => '0',
            ];

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => __('Too Many Requests')], 429, $headers);
            }

            abort(429, __('Too Many Requests'), $headers);
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);
        $remaining = max(0, $limit - RateLimiter::attempts($key));

        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', (string) $remaining);

        return $response;
    }

    /**
     * Routes that must not be blocked by the global flood limiter.
     */
    private function shouldSkip(Request $request): bool
    {
        return $request->is('up', 'callback/*', 'webhook/*', 'postback/*');
    }
}
