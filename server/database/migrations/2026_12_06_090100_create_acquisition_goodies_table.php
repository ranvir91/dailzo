<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acquisition_goodies', function (Blueprint $table) {
            $table->id();
            // 1 or 2 — which milestone-order slot this goodie belongs to.
            // Order 3's reward is an auto-issued coupon, not a goodie.
            $table->unsignedTinyInteger('milestone_order_number');
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            // Tie-break when more than one goodie is active for the same
            // slot — see AcquisitionGoodie::scopeForMilestone().
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['milestone_order_number', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acquisition_goodies');
    }
};
