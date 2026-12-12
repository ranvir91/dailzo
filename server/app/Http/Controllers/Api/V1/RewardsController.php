<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\WelcomeRewardService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RewardsController extends Controller
{
    public function __construct(private readonly WelcomeRewardService $welcomeRewards) {}

    public function welcome(Request $request): JsonResponse
    {
        $coupon = $this->welcomeRewards->pendingFor($request->user());

        $data = $coupon ? [
            ...$coupon->toArray(),
            'usedByUser' => 0,
        ] : null;

        return ApiResponse::success(['coupon' => $data], 'Welcome reward fetched successfully');
    }

    /** Idempotent — revealing an already-revealed (or never-pending) reward is a no-op. */
    public function revealWelcome(Request $request): JsonResponse
    {
        $this->welcomeRewards->markShown($request->user());

        return ApiResponse::success(null, 'Welcome reward revealed successfully');
    }
}
