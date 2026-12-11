<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Receives client-side error reports from the two Flutter apps, so crashes
 * that never touch a server endpoint still show up somewhere an admin can
 * read — see the 'mobile'/'delivery' log channels (config/logging.php) and
 * the /logs viewer (LogViewerController).
 */
class ClientLogController extends Controller
{
    public function mobile(Request $request): JsonResponse
    {
        return $this->store($request, 'mobile');
    }

    public function delivery(Request $request): JsonResponse
    {
        return $this->store($request, 'delivery');
    }

    private const LEVELS = ['error', 'warning'];

    private function store(Request $request, string $channel): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'stack' => ['nullable', 'string', 'max:8000'],
            'context' => ['nullable', 'array'],
            'app_version' => ['nullable', 'string', 'max:50'],
            'level' => ['nullable', 'string', Rule::in(self::LEVELS)],
        ]);

        $level = $data['level'] ?? 'error';

        Log::channel($channel)->{$level}($data['message'], [
            'app_version' => $data['app_version'] ?? null,
            'context' => $data['context'] ?? [],
            'user_id' => $request->user()?->id,
            'ip' => $request->ip(),
            'stack' => $data['stack'] ?? null,
        ]);

        return ApiResponse::success(null, 'Logged');
    }
}
