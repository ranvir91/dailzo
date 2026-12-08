<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_milestone_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Which milestone this row is for (1, 2, 3 — see AcquisitionService).
            $table->unsignedTinyInteger('milestone_order_number');
            // The order that earned/unlocked it. Set at placement time for
            // goodie milestones (1/2 — the packer needs to see it before the
            // order ships) and at delivery time for the coupon milestone (3).
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            // Milestones 1/2 only — which goodie was picked, if any were active.
            $table->foreignId('acquisition_goodie_id')->nullable()->constrained()->nullOnDelete();
            // Milestone 3 only — the auto-issued Coupon.
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            // Denormalized snapshot so this stays readable even if the
            // Coupon row is later edited or soft-deleted.
            $table->string('coupon_code')->nullable();
            // Set when the customer opens the in-app reveal for this reward.
            $table->timestamp('revealed_at')->nullable();
            $table->timestamps();

            // One reward per user per milestone slot — also doubles as the
            // idempotency guard against double-granting under a race (e.g.
            // two near-simultaneous "mark delivered" calls).
            $table->unique(['user_id', 'milestone_order_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_milestone_rewards');
    }
};
