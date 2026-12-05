<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Builds the response envelope every Dailzu API endpoint returns:
 *
 *   { "success": true,  "data": {...}, "message": "..." }
 *   { "success": false, "message": "...", "errors": [...] }
 *
 * Kept identical to the old NestJS `successResponse()` / `errorResponse()` helpers
 * so the Flutter app and admin panel need no changes.
 */
class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'Request successful', int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'message' => $message,
        ], $status);
    }

    /**
     * Like success(), but for list endpoints the client polls often
     * (products/categories): adds an ETag derived from the payload itself,
     * and short-circuits to a bodyless 304 when the client's cached copy
     * (sent as If-None-Match) already matches. On shared hosting with a
     * limited DB connection pool, a 304 is far cheaper than re-sending and
     * re-parsing the full list every time the app checks for updates.
     */
    public static function cached(mixed $data, Request $request, string $message = 'Request successful'): JsonResponse
    {
        $etag = '"'.md5((string) json_encode($data)).'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'public, max-age=60'];

        if (trim((string) $request->headers->get('If-None-Match'), '"') === trim($etag, '"')) {
            return response()->json(null, 304)->withHeaders($headers);
        }

        return self::success($data, $message)->withHeaders($headers);
    }

    public static function error(string $message, array $errors = [], int $status = 400): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => $errors ?: [$message],
        ], $status);
    }
}
