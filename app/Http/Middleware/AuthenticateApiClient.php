<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use App\Support\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-token authentication for third-party API clients, with IP allow-listing and a per-client rate limit.
 * Keys are stored only as SHA-256 hashes.
 */
class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        $token = $request->bearerToken();
        if (! $token) {
            return ApiError::response('unauthenticated', 'Send your API key as "Authorization: Bearer <key>".', 401);
        }

        $client = ApiClient::findByKey($token);
        if (! $client || ! $client->is_active) {
            return ApiError::response('invalid_api_key', 'The API key is invalid or has been revoked.', 401);
        }

        if (! $client->ipAllowed((string) $request->ip())) {
            return ApiError::response('ip_not_allowed', 'This API key cannot be used from your IP address.', 403);
        }

        $key = 'partner-api:'.$client->id;
        $limit = max(1, (int) $client->rate_limit);

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $wait = RateLimiter::availableIn($key);

            return ApiError::response('rate_limited', "Too many requests. Retry in {$wait} seconds.", 429, null, [
                'Retry-After' => $wait, 'X-RateLimit-Limit' => $limit, 'X-RateLimit-Remaining' => 0,
            ]);
        }
        RateLimiter::hit($key, 60);

        if ($client->last_used_at === null || $client->last_used_at->lt(now()->subMinutes(5))) {
            $client->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $request->attributes->set('api_client', $client);

        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', (string) RateLimiter::remaining($key, $limit));

        return $response;
    }
}
