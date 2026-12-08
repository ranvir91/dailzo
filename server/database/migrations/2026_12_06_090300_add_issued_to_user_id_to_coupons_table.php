<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            // Set only for coupons auto-issued to a specific user (e.g. the
            // acquisition-milestone cashback reward) — null for ordinary
            // admin-created coupons anyone can redeem. See
            // CouponService::resolveForCheckout().
            $table->foreignId('issued_to_user_id')->nullable()->after('id')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('issued_to_user_id');
        });
    }
};
