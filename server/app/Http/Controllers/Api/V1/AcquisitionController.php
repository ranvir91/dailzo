<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserMilestoneReward;
use App\Services\AcquisitionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcquisitionController extends Controller
{
    public function __construct(private readonly AcquisitionService $acquisition) {}

    public function status(Request $request): JsonResponse
    {
        return ApiResponse::success($this->acquisition->statusFor($request->user()), 'Acquisition status fetched successfully');
    }

    /** Idempotent — revealing an already-revealed reward just returns it unchanged. */
    public function reveal(Request $request, string $id): JsonResponse
    {
        $reward = UserMilestoneReward::where('user_id', $request->user()->id)->find($id);
        if (! $reward) {
            return ApiResponse::error('Reward not found', ['Reward not found'], 404);
        }

        if (! $reward->revealed_at) {
            $reward->update(['revealed_at' => now()]);
        }

        return ApiResponse::success($reward, 'Reward revealed successfully');
    }
}
