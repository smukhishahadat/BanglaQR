<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireApiScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $client = $request->attributes->get('api_client');

        if (! $client || ! $client->hasScope($scope)) {
            return ApiError::response('insufficient_scope', "This API key does not have the '{$scope}' scope.", 403);
        }

        return $next($request);
    }
}
