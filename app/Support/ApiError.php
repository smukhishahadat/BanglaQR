<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/** One error shape for the whole partner API: {"error": {"code", "message", "details"?}}. */
class ApiError
{
    public static function response(string $code, string $message, int $status, ?array $details = null, array $headers = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== null) {
            $error['details'] = $details;
        }

        return response()->json(['error' => $error], $status, $headers);
    }
}
