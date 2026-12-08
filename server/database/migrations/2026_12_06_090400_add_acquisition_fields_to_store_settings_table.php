<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->unsignedInteger('acquisition_milestone_window')->default(3);
            $table->unsignedInteger('acquisition_order2_deadline_days')->default(14);
            $table->unsignedInteger('acquisition_order3_deadline_days')->default(30);
            $table->json('acquisition_reminder_days')->nullable();
            $table->decimal('acquisition_coupon_amount', 10, 2)->default(150);
            $table->boolean('acquisition_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->dropColumn([
                'acquisition_milestone_window',
                'acquisition_order2_deadline_days',
                'acquisition_order3_deadline_days',
                'acquisition_reminder_days',
                'acquisition_coupon_amount',
                'acquisition_enabled',
            ]);
        });
    }
};
