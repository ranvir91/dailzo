<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\StoreSetting;
use App\Services\SmsService;
use Illuminate\Console\Command;

/**
 * Daily nudge for customers who are mid-funnel but haven't placed their next
 * milestone order yet — reminds at the same day-offsets for both the
 * order-2 ("surprise gift") and order-3 ("last chance") milestones, counted
 * from the delivery date of the previous milestone order.
 */
class SendAcquisitionReminders extends Command
{
    protected $signature = 'acquisition:send-reminders';

    protected $description = 'SMS customers who are close to an acquisition-milestone deadline but have not placed their next order yet.';

    public function __construct(private readonly SmsService $sms)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $settings = StoreSetting::current();
        if (! $settings->acquisition_enabled) {
            return self::SUCCESS;
        }

        $window = (int) $settings->acquisition_milestone_window;
        $days = is_array($settings->acquisition_reminder_days) ? $settings->acquisition_reminder_days : [];

        foreach ($days as $daysAgo) {
            if ($window >= 2) {
                $this->remindForMilestone(1, 2, (int) $daysAgo, 'acquisition_order2_reminder');
            }
            if ($window >= 3) {
                $this->remindForMilestone(2, 3, (int) $daysAgo, 'acquisition_order3_reminder');
            }
        }

        return self::SUCCESS;
    }

    /**
     * Finds users whose $fromMilestone-th delivered order landed exactly
     * $daysAgo days ago and who haven't reached $toMilestone yet, then SMS's
     * them via $template.
     */
    private function remindForMilestone(int $fromMilestone, int $toMilestone, int $daysAgo, string $template): void
    {
        $targetDate = now()->subDays($daysAgo)->toDateString();

        $deliveredOnTarget = Order::where('status', 'DELIVERED')
            ->whereDate('updated_at', $targetDate)
            ->with('user')
            ->get()
            ->groupBy('user_id');

        foreach ($deliveredOnTarget as $userId => $orders) {
            $user = $orders->first()->user;
            if (! $user || ! $user->phone) {
                continue;
            }

            $deliveredCount = Order::where('user_id', $userId)->where('status', 'DELIVERED')->count();
            if ($deliveredCount !== $fromMilestone) {
                continue;
            }

            $alreadyAtNextMilestone = $user->milestoneRewards()
                ->where('milestone_order_number', $toMilestone)
                ->exists();
            if ($alreadyAtNextMilestone) {
                continue;
            }

            $this->sms->send($user->phone, $template, ['milestone' => $toMilestone]);
        }
    }
}
