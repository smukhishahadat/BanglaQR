<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPspSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('bangla_qr.psp_secret');

        if (! $secret) {
            return response()->json(['message' => 'PSP callback secret is not configured.'], 503);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($expected, (string) $request->header('X-Signature', ''))) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        return $next($request);
    }
}
